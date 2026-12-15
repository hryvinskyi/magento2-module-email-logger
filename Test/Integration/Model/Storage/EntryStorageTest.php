<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model\Storage;

use Hryvinskyi\ActivityLog\Api\ActivityRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Storage\EntryWriter;
use Hryvinskyi\EmailLogger\Model\Storage\NewAttachment;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * A logged mail is stored with its addresses and files in the database and read back through the entry repository; it
 * goes when the journal deletes its activity, and storing it never breaks a transaction its caller holds
 */
#[DbIsolation(true)]
class EntryStorageTest extends TestCase
{
    private const UNKNOWN_ACTIVITY_ID = 2000000000;

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var EmailEntries|null
     */
    private ?EmailEntries $entries = null;

    /**
     * @var EmailLogEntryRepositoryInterface|null
     */
    private ?EmailLogEntryRepositoryInterface $repository = null;

    /**
     * @var EntryWriter|null
     */
    private ?EntryWriter $writer = null;

    /**
     * @var AdapterInterface|null
     */
    private ?AdapterInterface $connection = null;

    protected function setUp(): void
    {
        $this->entries = $this->created(EmailEntries::class);
        $this->repository = $this->service(EmailLogEntryRepositoryInterface::class);
        $this->writer = $this->service(EntryWriter::class);
        $this->connection = $this->service(ResourceConnection::class)->getConnection();
    }

    public function testAnEntryWithAddressesOfEveryRoleReadsBackWithItsFieldsAndAddresses(): void
    {
        [$activityId, $correlationId] = $this->entries()->activity();
        $mail = $this->entries()->mail(
            addresses: [
                $this->entries()->address(AddressRole::From, 'store@example.com', 'Store'),
                $this->entries()->address(AddressRole::To, 'jane@example.com', 'Jane Doe'),
                $this->entries()->address(AddressRole::Cc, 'copy@example.com'),
                $this->entries()->address(AddressRole::Bcc, 'hidden@example.com', 'Hidden'),
                $this->entries()->address(AddressRole::ReplyTo, 'support@example.com', 'Support'),
            ],
            storeId: 1,
            sentAt: '2026-03-04 05:06:07',
            subject: 'Your invoice',
            content: '<p>Invoice</p>',
            contentType: BodyType::Html,
            status: EmailStatus::Failed,
            statusMessage: '550 mailbox unavailable',
            recipients: 'Jane Doe <jane@example.com>',
            cc: '<copy@example.com>',
            bcc: 'Hidden <hidden@example.com>'
        );

        $entryId = $this->writer()->add($mail, $activityId, $correlationId);
        $entry = $this->repository()->get($entryId);

        self::assertSame($entryId, $entry->getId());
        self::assertSame($activityId, $entry->getActivityId());
        self::assertSame($correlationId, $entry->getCorrelationId());
        self::assertSame('Store <store@example.com>', $entry->getSender());
        self::assertSame('Jane Doe <jane@example.com>', $entry->getRecipients());
        self::assertSame('<copy@example.com>', $entry->getCc());
        self::assertSame('Hidden <hidden@example.com>', $entry->getBcc());
        self::assertSame('Your invoice', $entry->getSubject());
        self::assertTrue($entry->hasContent());
        self::assertSame(BodyType::Html, $entry->getContentType());
        self::assertSame(1, $entry->getStoreId());
        self::assertSame(EmailStatus::Failed, $entry->getStatus());
        self::assertSame('550 mailbox unavailable', $entry->getStatusMessage());
        self::assertSame('2026-03-04 05:06:07', $entry->getSentAt());
        self::assertSame(
            [
                ['from', 'store@example.com', 'Store'],
                ['to', 'jane@example.com', 'Jane Doe'],
                ['cc', 'copy@example.com', null],
                ['bcc', 'hidden@example.com', 'Hidden'],
                ['reply_to', 'support@example.com', 'Support'],
            ],
            array_map(
                static fn (EmailAddressInterface $address): array => [
                    $address->getRole()->value,
                    $address->getEmail(),
                    $address->getName(),
                ],
                $entry->getAddresses()
            )
        );
    }

    public function testContentLargerThanSixtyFourKilobytesIsReadBackWhole(): void
    {
        $content = '<html><body>' . str_repeat('<p>Ünïcödé línë of the message</p>', 3000) . '</body></html>';
        self::assertGreaterThan(65535, strlen($content));

        $entryId = $this->entries()->unjournaled(
            $this->entries()->mail(content: $content, contentType: BodyType::Html)
        );

        self::assertSame($content, $this->repository()->getContent($entryId));
    }

    public function testAnEntryIsFoundByItsActivityAndAnUnknownActivityFindsNone(): void
    {
        [$entryId, $activityId] = $this->entries()->journaled($this->entries()->mail());

        self::assertSame($entryId, $this->repository()->getByActivityId($activityId)?->getId());
        self::assertNull($this->repository()->getByActivityId(self::UNKNOWN_ACTIVITY_ID));
    }

    public function testDeletingTheActivityInTheJournalRemovesTheEntryWithItsAddressesAndFiles(): void
    {
        [$entryId, $activityId] = $this->entries()->journaled($this->entries()->mail(
            addresses: [
                $this->entries()->address(AddressRole::To, 'jane@example.com'),
                $this->entries()->address(AddressRole::Cc, 'copy@example.com'),
            ],
            attachments: [$this->attachment('invoice.pdf', '%PDF-1.4'), $this->attachment('terms.pdf', null)]
        ));
        self::assertSame(2, $this->addressRowsOf($entryId));
        self::assertSame(2, $this->attachmentRowsOf($entryId));

        $this->service(ActivityRepositoryInterface::class)->deleteByIds([$activityId]);

        self::assertSame(0, $this->addressRowsOf($entryId));
        self::assertSame(0, $this->attachmentRowsOf($entryId));
        $this->expectException(NoSuchEntityException::class);
        $this->repository()->get($entryId);
    }

    public function testRemovingTheMailAnEntryResentKeepsTheEntryAndForgetsWhereItCameFrom(): void
    {
        [$originalId, $originalActivityId] = $this->entries()->journaled($this->entries()->mail());
        [$resentId] = $this->entries()->journaled($this->entries()->mail(resentFromEntryId: $originalId));
        self::assertSame($originalId, $this->repository()->get($resentId)->getResentFromEntryId());

        $this->service(ActivityRepositoryInterface::class)->deleteByIds([$originalActivityId]);

        self::assertNull($this->repository()->get($resentId)->getResentFromEntryId());
    }

    public function testAFileNobodyStoredIsRefusedAndHasNoBytes(): void
    {
        $entryId = $this->entries()->unjournaled($this->entries()->mail(
            attachments: [$this->attachment('invoice.pdf', '%PDF-1.4')]
        ));
        $stored = $this->repository()->get($entryId)->getAttachments()[0]->getId();
        $unknown = $stored + 1000000;

        self::assertSame('%PDF-1.4', $this->repository()->getAttachmentContent($stored));
        self::assertNull($this->repository()->getAttachmentContent($unknown));
        $this->expectException(NoSuchEntityException::class);
        $this->repository()->getAttachment($unknown);
    }

    public function testFileTextsLongerThanTheirColumnsAreStoredCutRatherThanFailingTheWrite(): void
    {
        $mode = $this->connection()->fetchOne('SELECT @@SESSION.sql_mode');
        $this->connection()->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
        try {
            $entryId = $this->entries()->unjournaled($this->entries()->mail(attachments: [
                $this->attachment(
                    str_repeat('Ж', 300),
                    'payload',
                    'application/' . str_repeat('x', 200),
                    str_repeat('c', 300) . '@example.com'
                ),
            ]));
        } finally {
            $this->connection()->query('SET SESSION sql_mode = ?', [(string) $mode]);
        }

        $file = $this->repository()->get($entryId)->getAttachments()[0];
        self::assertSame(
            [str_repeat('Ж', 255), substr('application/' . str_repeat('x', 200), 0, 128), str_repeat('c', 255)],
            [$file->getFileName(), $file->getContentType(), $file->getContentId()]
        );
    }

    public function testAWriteThatFailsInsideTheCallersTransactionLeavesThatTransactionCommittable(): void
    {
        $level = $this->connection()->getTransactionLevel();
        $this->connection()->beginTransaction();

        $failed = false;
        try {
            $this->writer()->add($this->entries()->mail(), self::UNKNOWN_ACTIVITY_ID, 'unknown-activity');
        } catch (\Throwable) {
            $failed = true;
        }
        $this->connection()->commit();

        self::assertTrue($failed, 'An entry linked to an activity that does not exist must not be stored.');
        self::assertSame($level, $this->connection()->getTransactionLevel());
    }

    /**
     * With no transaction open, the entry and its addresses are stored together or not at all
     *
     * The write is made to fail between the two by an address that cannot be read.
     */
    #[DbIsolation(false)]
    public function testAWriteThatFailsWithNoTransactionOpenLeavesNoEntryBehind(): void
    {
        $subject = 'Unreadable address ' . bin2hex(random_bytes(6));
        $unreadable = new class implements EmailAddressInterface {
            public function getRole(): AddressRole
            {
                throw new \RuntimeException('The address cannot be read.');
            }

            public function getEmail(): string
            {
                throw new \RuntimeException('The address cannot be read.');
            }

            public function getName(): ?string
            {
                return null;
            }
        };
        $table = $this->connection()->getTableName('hryvinskyi_email_log');

        try {
            self::assertSame(0, $this->connection()->getTransactionLevel());
            $failed = false;
            try {
                $this->entries()->unjournaled($this->entries()->mail(addresses: [$unreadable], subject: $subject));
            } catch (\RuntimeException) {
                $failed = true;
            }

            self::assertTrue($failed);
            self::assertSame(0, $this->connection()->getTransactionLevel());
            self::assertSame(0, (int) $this->connection()->fetchOne(
                $this->connection()->select()->from($table, ['COUNT(*)'])->where('email_subject = ?', $subject)
            ));
        } finally {
            $this->connection()->delete($table, ['email_subject = ?' => $subject]);
        }
    }

    public function testADisplayNameLongerThanItsColumnIsStoredCutRatherThanFailingTheWrite(): void
    {
        $mode = $this->connection()->fetchOne('SELECT @@SESSION.sql_mode');
        $this->connection()->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
        try {
            $entryId = $this->entries()->unjournaled($this->entries()->mail(addresses: [
                $this->entries()->address(AddressRole::To, 'jane@example.com', str_repeat('Ж', 300)),
            ]));
        } finally {
            $this->connection()->query('SET SESSION sql_mode = ?', [(string) $mode]);
        }

        self::assertSame(str_repeat('Ж', 255), $this->repository()->get($entryId)->getAddresses()[0]->getName());
    }

    /**
     * Number of stored address rows of an entry
     *
     * @param int $entryId
     * @return int
     */
    private function addressRowsOf(int $entryId): int
    {
        $select = $this->connection()->select()
            ->from($this->connection()->getTableName('hryvinskyi_email_log_address'), ['COUNT(*)'])
            ->where('log_entry_id = ?', $entryId);

        return (int) $this->connection()->fetchOne($select);
    }

    /**
     * Number of stored file rows of an entry
     *
     * @param int $entryId
     * @return int
     */
    private function attachmentRowsOf(int $entryId): int
    {
        $select = $this->connection()->select()
            ->from($this->connection()->getTableName('hryvinskyi_email_log_attachment'), ['COUNT(*)'])
            ->where('log_entry_id = ?', $entryId);

        return (int) $this->connection()->fetchOne($select);
    }

    /**
     * A file of a mail to be stored, with its bytes or, given null, listed without them
     *
     * @param string $fileName
     * @param string|null $content
     * @param string $contentType
     * @param string|null $contentId
     * @return NewAttachment
     */
    private function attachment(
        string $fileName,
        ?string $content,
        string $contentType = 'application/pdf',
        ?string $contentId = null
    ): NewAttachment {
        $attachment = Bootstrap::getObjectManager()->create(NewAttachment::class, [
            'fileName' => $fileName,
            'contentType' => $contentType,
            'disposition' => AttachmentDisposition::Attachment,
            'size' => 8,
            'content' => $content,
            'contentId' => $contentId,
        ]);
        self::assertInstanceOf(NewAttachment::class, $attachment);

        return $attachment;
    }

    /**
     * A new object from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function created(string $type): object
    {
        $object = Bootstrap::getObjectManager()->create($type);
        self::assertInstanceOf($type, $object);

        return $object;
    }

    /**
     * A service from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function service(string $type): object
    {
        $service = Bootstrap::getObjectManager()->get($type);
        self::assertInstanceOf($type, $service);

        return $service;
    }

    /**
     * @return EmailEntries
     */
    private function entries(): EmailEntries
    {
        return $this->entries ?? self::fail('The entries are set before each test.');
    }

    /**
     * @return EmailLogEntryRepositoryInterface
     */
    private function repository(): EmailLogEntryRepositoryInterface
    {
        return $this->repository ?? self::fail('The repository is set before each test.');
    }

    /**
     * @return EntryWriter
     */
    private function writer(): EntryWriter
    {
        return $this->writer ?? self::fail('The writer is set before each test.');
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->connection ?? self::fail('The connection is set before each test.');
    }
}
