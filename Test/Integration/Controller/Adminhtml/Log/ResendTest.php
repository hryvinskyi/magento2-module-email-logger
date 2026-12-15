<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\Log;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Resend\EmailResender;
use Hryvinskyi\EmailLogger\Model\Resend\MessageRebuilder;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\AdminPageTestCase;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\RecordingTransportFactory;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailSnapshotInterface;
use Hryvinskyi\EmailTransport\Api\DeliveryNoteFactoryInterface;
use Hryvinskyi\EmailTransport\Api\DeliveryNotesInterface;
use Hryvinskyi\EmailTransport\Api\MessageReaderInterface;
use Hryvinskyi\EmailTransport\Model\MessageRewriter;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;

/**
 * Resending a logged mail from the admin: the mail is rebuilt from the log and handed to the store's transport in the
 * store view it was first sent from, so the log records it again as a mail pointing to the original
 *
 * Each test begins in the admin store, as an admin request does, so a resend is logged only where the store view it
 * is sent from logs mail. The parent class adds the access tests of the action: allowed with "Resend emails", refused
 * without it.
 */
#[DbIsolation(true)]
class ResendTest extends AdminPageTestCase
{
    private const RESEND = 'backend/hryvinskyi_email_log/log/resend';
    private const SUBJECT = 'Your invoice #1001';
    private const HTML = '<p>Grüße — your invoice is attached.</p><img src="cid:logo@example.com">';
    private const PDF = "%PDF-1.4\nfake invoice\n%%EOF";
    private const PNG = "\x89PNG\r\n\x1a\nlogo";

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_EmailLogger::resend';

    /**
     * @var string
     */
    protected $uri = self::RESEND;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var RecordingTransportFactory|null
     */
    private ?RecordingTransportFactory $transports = null;

    /**
     * @var int|null
     */
    private ?int $storeBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transports = RecordingTransportFactory::replaceIn(self::objects());
        $stores = self::service(StoreManagerInterface::class);
        $this->storeBefore = (int) $stores->getStore()->getId();
        $stores->setCurrentStore(Store::DEFAULT_STORE_ID);
    }

    protected function tearDown(): void
    {
        self::objects()->removeSharedInstance(MessageRebuilder::class);
        self::objects()->removeSharedInstance(EmailResender::class);
        self::objects()->removeSharedInstance(MessageRewriter::class);
        self::service(StoreManagerInterface::class)->setCurrentStore($this->storeBefore());
        RecordingTransportFactory::restore(self::objects());
        parent::tearDown();
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheResentMailCarriesTheLoggedOneAndIsLoggedAsResentFromIt(): void
    {
        [$originalId, $originalActivityId] = $this->seedOriginal();
        $original = self::service(EmailLogEntryRepositoryInterface::class)->get($originalId);

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        $mail = $this->onlySent();
        self::assertSame([['store@example.com', 'Store']], self::addresses($mail->getFrom()));
        self::assertSame(
            [['jane@example.com', 'Jane Doe'], ['second@example.com', null]],
            self::addresses($mail->getTo())
        );
        self::assertSame([['copy@example.com', null]], self::addresses($mail->getCc()));
        self::assertSame([['hidden@example.com', 'Hidden']], self::addresses($mail->getBcc()));
        self::assertSame([['support@example.com', 'Support']], self::addresses($mail->getReplyTo()));
        self::assertSame(self::SUBJECT, $mail->getSubject());
        self::assertSame(self::HTML, $mail->getBody()?->getContent());
        self::assertSame(BodyType::Html, $mail->getBody()->getType());
        self::assertEqualsCanonicalizing(
            [
                ['invoice-1001.pdf', 'application/pdf', 'attachment', null, self::PDF],
                ['logo.png', 'image/png', 'inline', 'logo@example.com', self::PNG],
            ],
            array_map(
                static fn (MailAttachmentInterface $file): array => [
                    $file->getFileName(),
                    $file->getContentType(),
                    $file->getDisposition()->value,
                    $file->getContentId(),
                    $file->getContent(),
                ],
                $mail->getAttachments()
            )
        );

        $resent = $this->newestEntry();
        self::assertNotSame($originalId, $resent->getId());
        self::assertSame($originalId, $resent->getResentFromEntryId());
        self::assertSame($this->defaultStoreId(), $resent->getStoreId());
        $newActivityId = $resent->getActivityId();
        self::assertNotNull($newActivityId);
        $success = $this->getMessages(MessageInterface::TYPE_SUCCESS);
        self::assertCount(1, $success);
        self::assertIsString($success[0]);
        self::assertStringContainsString('The email was resent.', $success[0]);
        self::assertStringContainsString(
            sprintf('/activitylog/activity/view/id/%d/', $newActivityId),
            $success[0]
        );
        $this->assertRedirect(self::stringContains(
            sprintf('/activitylog/activity/view/id/%d/', $originalActivityId)
        ));
        self::assertEquals($original, self::service(EmailLogEntryRepositoryInterface::class)->get($originalId));
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailSentToAnotherAddressGoesToThatAddressAlone(): void
    {
        [$originalId] = $this->seedOriginal();

        $this->post(self::RESEND, ['entry_id' => (string) $originalId, 'recipient' => 'qa@example.com']);

        $mail = $this->onlySent();
        self::assertSame([['qa@example.com', null]], self::addresses($mail->getTo()));
        self::assertSame([], $mail->getCc());
        self::assertSame([], $mail->getBcc());
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testARoleThatMayNotReadContentCannotSendItToAnotherAddress(): void
    {
        [$originalId] = $this->seedOriginal();
        $this->deny('Hryvinskyi_EmailLogger::content');

        $this->post(self::RESEND, ['entry_id' => (string) $originalId, 'recipient' => 'qa@example.com']);

        self::assertSame([], $this->transports()->sent());
        $this->assertSessionMessages(
            self::equalTo([
                'The email was not resent: sending it to another address needs the permission to view message content.',
            ]),
            MessageInterface::TYPE_ERROR
        );
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testARoleThatMayNotResendIsDeniedAndNothingIsSent(): void
    {
        [$originalId] = $this->seedOriginal();
        $this->deny('Hryvinskyi_EmailLogger::resend');

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertSame(403, $this->httpResponse()->getHttpResponseCode());
        self::assertSame([], $this->transports()->sent());
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAResendRequestedByGetSendsNothing(): void
    {
        [$originalId] = $this->seedOriginal();

        $this->httpRequest()->setMethod(HttpRequest::METHOD_GET)->setParams(['entry_id' => (string) $originalId]);
        $this->dispatch(self::RESEND);

        self::assertSame(404, $this->httpResponse()->getHttpResponseCode());
        self::assertSame([], $this->transports()->sent());
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailWhoseContentWasNotSavedIsNotResent(): void
    {
        [$originalId] = $this->seedOriginal(null);

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertSame([], $this->transports()->sent());
        $this->assertSessionMessages(
            self::equalTo(['This email cannot be resent because its content was not saved.']),
            MessageInterface::TYPE_ERROR
        );
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAnAddressAMailCannotCarryIsRefusedAndNothingIsSent(): void
    {
        [$originalId] = $this->seedOriginal();

        $this->post(self::RESEND, ['entry_id' => (string) $originalId, 'recipient' => 'new@@example.com']);

        self::assertSame([], $this->transports()->sent());
        $this->assertSessionMessages(
            self::equalTo(['&quot;new@@example.com&quot; is not an email address a mail can be sent to.']),
            MessageInterface::TYPE_ERROR
        );
    }

    /**
     * A store whose mail no adapter of the rewrite port knows: the port's own refusal is what the admin reads
     */
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailNoAdapterCanRewriteIsRefusedWithThePortsReasonAndNothingIsSent(): void
    {
        [$originalId] = $this->seedOriginal();
        $objects = self::objects();
        $objects->removeSharedInstance(MessageRebuilder::class);
        $objects->removeSharedInstance(EmailResender::class);
        $objects->addSharedInstance(
            $objects->create(MessageRewriter::class, ['rewriters' => []]),
            MessageRewriter::class
        );

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertSame([], $this->transports()->sent());
        $this->assertSessionMessages(
            self::equalTo(['This email cannot be rewritten: no adapter knows how it is built.']),
            MessageInterface::TYPE_ERROR
        );
    }

    #[Config('email_logger/general/enabled', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAResendTheLogDoesNotRecordIsSaidToBeUnlogged(): void
    {
        [$originalId] = $this->seedOriginal();

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertCount(1, $this->transports()->sent());
        $this->assertSessionMessages(
            self::equalTo(['The email was resent. It was not logged.']),
            MessageInterface::TYPE_SUCCESS
        );
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testATransportFailureIsShownWithTheServersAnswer(): void
    {
        [$originalId] = $this->seedOriginal();
        $this->transports()->failWith(new MailException(
            __('Transport error: Unable to send mail at this time.'),
            new \RuntimeException('550 mailbox unavailable')
        ));

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        $this->assertSessionMessages(
            self::equalTo([
                'The email could not be resent: Transport error: Unable to send mail at this time.'
                . ' — 550 mailbox unavailable',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSessionMessages(self::isEmpty(), MessageInterface::TYPE_SUCCESS);
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '1', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAResendTheStoreHeldBackIsReportedAsNotSentWithTheReasonAndItsLog(): void
    {
        [$originalId] = $this->seedOriginal();

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertSame([], $this->transports()->sent());
        $this->assertSessionMessages(self::isEmpty(), MessageInterface::TYPE_SUCCESS);
        $warnings = $this->getMessages(MessageInterface::TYPE_WARNING);
        self::assertCount(1, $warnings);
        self::assertIsString($warnings[0]);
        self::assertStringContainsString('The email was not sent: Email sending is turned off', $warnings[0]);
        self::assertStringContainsString(
            sprintf('/activitylog/activity/view/id/%d/', $this->newestEntry()->getActivityId()),
            $warnings[0]
        );
    }

    #[Config('email_logger/general/enabled', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAResendSentElsewhereNamesWhereItWentAndWhy(): void
    {
        [$originalId] = $this->seedOriginal();
        $this->transports()->onSend(static function (EmailMessageInterface $sent): void {
            self::service(DeliveryNotesInterface::class)->add(
                $sent,
                self::service(DeliveryNoteFactoryInterface::class)->redirected(
                    ['qa@example.com'],
                    'Mail of this environment goes to the QA mailbox.'
                )
            );
        });

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertCount(1, $this->transports()->sent());
        $this->assertSessionMessages(self::isEmpty(), MessageInterface::TYPE_SUCCESS);
        $this->assertSessionMessages(
            self::equalTo([
                'The email was sent to qa@example.com instead of its recipients: Mail of this environment goes to the'
                . ' QA mailbox. It was not logged.',
            ]),
            MessageInterface::TYPE_WARNING
        );
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAnUnexpectedFailureIsShownAsANeutralSentenceWithoutItsDetails(): void
    {
        [$originalId] = $this->seedOriginal();
        $rebuilder = $this->createMock(MessageRebuilder::class);
        $rebuilder->method('rebuild')->willThrowException(new \UnexpectedValueException(
            "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'hryvinskyi_email_log_attachment' doesn't exist"
        ));
        self::objects()->addSharedInstance($rebuilder, MessageRebuilder::class);

        $this->post(self::RESEND, ['entry_id' => (string) $originalId]);

        self::assertSame([], $this->transports()->sent());
        $this->assertSessionMessages(
            self::equalTo(['The email could not be resent. The error is in the log.']),
            MessageInterface::TYPE_ERROR
        );
    }

    /**
     * Store the logged mail to resend, with its activity: an address of every role, its HTML content, an attached PDF
     * and an inline logo, under the default store view
     *
     * @param string|null $content The saved content, or null when none was saved
     * @return array{int, int} The entry id and its activity id
     */
    private function seedOriginal(?string $content = self::HTML): array
    {
        $entries = self::entries();

        return $entries->journaled($entries->mail(
            addresses: [
                $entries->address(AddressRole::From, 'store@example.com', 'Store'),
                $entries->address(AddressRole::To, 'jane@example.com', 'Jane Doe'),
                $entries->address(AddressRole::To, 'second@example.com'),
                $entries->address(AddressRole::Cc, 'copy@example.com'),
                $entries->address(AddressRole::Bcc, 'hidden@example.com', 'Hidden'),
                $entries->address(AddressRole::ReplyTo, 'support@example.com', 'Support'),
            ],
            storeId: $this->defaultStoreId(),
            subject: self::SUBJECT,
            content: $content,
            contentType: $content === null ? null : BodyType::Html,
            recipients: 'Jane Doe <jane@example.com>, <second@example.com>',
            cc: '<copy@example.com>',
            bcc: 'Hidden <hidden@example.com>',
            attachments: [
                self::attachment('invoice-1001.pdf', self::PDF, strlen(self::PDF)),
                self::attachment(
                    'logo.png',
                    self::PNG,
                    strlen(self::PNG),
                    'image/png',
                    AttachmentDisposition::Inline,
                    'logo@example.com'
                ),
            ]
        ));
    }

    /**
     * The one mail the transport was handed, as it reached it
     *
     * @return MailSnapshotInterface
     */
    private function onlySent(): MailSnapshotInterface
    {
        $sent = $this->transports()->sent();
        self::assertCount(1, $sent, 'One mail reached the transport.');

        return self::service(MessageReaderInterface::class)->read($sent[0]);
    }

    /**
     * The entry stored last
     *
     * @return EmailLogEntryInterface
     */
    private function newestEntry(): EmailLogEntryInterface
    {
        $connection = self::service(ResourceConnection::class)->getConnection();
        $id = $connection->fetchOne($connection->select()->from(
            self::service(ResourceConnection::class)->getTableName(EntryTable::TABLE),
            ['MAX(' . EntryTable::ID . ')']
        ));
        self::assertIsNumeric($id);

        return self::service(EmailLogEntryRepositoryInterface::class)->get((int) $id);
    }

    /**
     * @param list<MailAddressInterface> $addresses
     * @return list<array{string, string|null}>
     */
    private static function addresses(array $addresses): array
    {
        return array_map(
            static fn (MailAddressInterface $address): array => [$address->getEmail(), $address->getName()],
            $addresses
        );
    }

    /**
     * @return int
     */
    private function defaultStoreId(): int
    {
        return (int) self::service(StoreManagerInterface::class)->getStore('default')->getId();
    }

    /**
     * @return ObjectManager
     */
    private static function objects(): ObjectManager
    {
        $objects = Bootstrap::getObjectManager();
        self::assertInstanceOf(ObjectManager::class, $objects);

        return $objects;
    }

    /**
     * @return RecordingTransportFactory
     */
    private function transports(): RecordingTransportFactory
    {
        return $this->transports ?? self::fail('The transports are set before each test.');
    }

    /**
     * The store the test began in
     *
     * @return int
     */
    private function storeBefore(): int
    {
        return $this->storeBefore ?? self::fail('The store is read before each test.');
    }
}
