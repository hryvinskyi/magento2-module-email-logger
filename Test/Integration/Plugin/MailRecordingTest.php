<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Plugin;

use Hryvinskyi\ActivityLog\Api\Data\Outcome;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Recording\EntryAssembler;
use Hryvinskyi\EmailLogger\Model\Storage\EntryWriter;
use Hryvinskyi\EmailLogger\Model\Storage\StoredValueLimit;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\RecipientHeader;
use Hryvinskyi\EmailTransport\Api\DeliveryNoteFactoryInterface;
use Hryvinskyi\EmailTransport\Api\DeliveryNotesInterface;
use Hryvinskyi\EmailTransport\Api\MessageRewriterInterface;
use Hryvinskyi\EmailTransport\Model\Symfony\SymfonyMessageSource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\MixedPart;
use Symfony\Component\Mime\Part\TextPart;

/**
 * Every mail the store hands to the mail transport is logged as an activity of the "email" channel with its entry, and
 * logging it never changes what the sender of the mail sees
 */
#[DbIsolation(true)]
class MailRecordingTest extends MailSendingTestCase
{
    private const REDIRECTED_TO = 'qa@example.com';
    private const REDIRECT_REASON = 'Mail of this environment goes to the QA mailbox.';
    private const HOLD_REASON = 'Mail of this environment is not sent.';
    private const LOGO_NAME = 'logo.png';
    private const LOGO_ID = 'logo@example.com';
    private const PDF_NAME = 'invoice-1001.pdf';
    private const ONE_MEGABYTE = 1048576;

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testASentMailIsLoggedWithItsAddressesAndLinkedToOneSuccessfulEmailActivity(): void
    {
        $mail = $this->mail();
        $before = gmdate('Y-m-d H:i:s');

        $this->transport($mail)->sendMessage();

        $after = gmdate('Y-m-d H:i:s');
        self::assertSame([$mail], $this->delivered());
        $activity = $this->onlyNewEmailActivity();
        self::assertSame(Outcome::Success, $activity->getOutcome());
        self::assertSame(self::SUBJECT, $activity->getAction());
        $entry = $this->entryOf($activity);
        self::assertSame($activity->getCorrelationId(), $entry->getCorrelationId());
        self::assertSame('Store <store@example.com>', $entry->getSender());
        self::assertSame('Jane Doe <jane@example.com>, <second@example.com>', $entry->getRecipients());
        self::assertSame('<copy@example.com>', $entry->getCc());
        self::assertSame('Hidden <hidden@example.com>', $entry->getBcc());
        self::assertSame(self::SUBJECT, $entry->getSubject());
        self::assertSame($this->defaultStoreId(), $entry->getStoreId());
        self::assertSame(EmailStatus::Sent, $entry->getStatus());
        self::assertNull($entry->getStatusMessage());
        self::assertGreaterThanOrEqual($before, $entry->getSentAt());
        self::assertLessThanOrEqual($after, $entry->getSentAt());
        self::assertEqualsCanonicalizing(
            [
                ['from', 'store@example.com', 'Store'],
                ['to', 'jane@example.com', 'Jane Doe'],
                ['to', 'second@example.com', null],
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

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testTheHtmlOfAMailSentQuotedPrintableIsSavedAsTheTemplateMadeIt(): void
    {
        $mail = $this->mail();
        self::assertStringNotContainsString(self::HTML, $mail->getBodyText(), 'The body goes out encoded.');

        $this->transport($mail)->sendMessage();

        $entry = $this->entryOf($this->onlyNewEmailActivity());
        self::assertSame(BodyType::Html, $entry->getContentType());
        $content = $this->service(EmailLogEntryRepositoryInterface::class)->getContent($entry->getId());
        self::assertSame(self::HTML, $content);
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_attachments', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailLoggedWhileContentSavingIsOffHasNoContentAndKeepsNoFile(): void
    {
        $this->transport($this->mailCarrying([$this->pdf()]))->sendMessage();

        $entry = $this->entryOf($this->onlyNewEmailActivity());
        self::assertSame(EmailStatus::Sent, $entry->getStatus());
        self::assertFalse($entry->hasContent());
        self::assertNull($entry->getContentType());
        self::assertNull($this->service(EmailLogEntryRepositoryInterface::class)->getContent($entry->getId()));
        self::assertSame([[self::PDF_NAME, false]], $this->savedFlags($entry));
        $this->assertNoBytesStored($entry);
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_attachments', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/attachment_max_size', '10', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testEveryFileOfAMailIsListedAndItsBytesAreKeptAsTheyWereSent(): void
    {
        $this->transport($this->mailCarrying([$this->logo(), $this->pdf()]))->sendMessage();

        $entry = $this->entryOf($this->onlyNewEmailActivity());
        $repository = $this->service(EmailLogEntryRepositoryInterface::class);
        self::assertSame(BodyType::Html, $entry->getContentType());
        self::assertSame(self::HTML, $repository->getContent($entry->getId()), 'The HTML among the files is saved.');
        self::assertSame(
            [
                [
                    self::LOGO_NAME,
                    'image/png',
                    AttachmentDisposition::Inline,
                    self::LOGO_ID,
                    strlen(self::logoBytes()),
                    true,
                ],
                [
                    self::PDF_NAME,
                    'application/pdf',
                    AttachmentDisposition::Attachment,
                    null,
                    strlen(self::pdfBytes()),
                    true,
                ],
            ],
            array_map(
                static fn (EmailAttachmentInterface $file): array => [
                    $file->getFileName(),
                    $file->getContentType(),
                    $file->getDisposition(),
                    $file->getContentId(),
                    $file->getSize(),
                    $file->isSaved(),
                ],
                $entry->getAttachments()
            )
        );
        [$logo, $pdf] = $entry->getAttachments();
        self::assertSame(self::logoBytes(), $repository->getAttachmentContent($logo->getId()));
        self::assertSame(self::pdfBytes(), $repository->getAttachmentContent($pdf->getId()));
        $download = $repository->getAttachment($pdf->getId());
        self::assertSame(
            [self::PDF_NAME, 'application/pdf', true],
            [$download->getFileName(), $download->getContentType(), $download->isSaved()]
        );
    }

    /**
     * The limit is inclusive: a file of exactly the limit is kept, one byte more is only listed
     */
    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_attachments', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/attachment_max_size', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAFileLargerThanTheSizeLimitIsListedWithItsSizeButNotSaved(): void
    {
        $fits = str_repeat('a', self::ONE_MEGABYTE);
        $tooLarge = str_repeat('b', self::ONE_MEGABYTE + 1);

        $this->transport($this->mailCarrying([
            $this->file('fits.pdf', 'application/pdf', $fits),
            $this->file('too-large.pdf', 'application/pdf', $tooLarge),
        ]))->sendMessage();

        $entry = $this->entryOf($this->onlyNewEmailActivity());
        self::assertSame(
            [['fits.pdf', self::ONE_MEGABYTE, true], ['too-large.pdf', self::ONE_MEGABYTE + 1, false]],
            array_map(
                static fn (EmailAttachmentInterface $file): array => [
                    $file->getFileName(),
                    $file->getSize(),
                    $file->isSaved(),
                ],
                $entry->getAttachments()
            )
        );
        [$kept, $listed] = $entry->getAttachments();
        $repository = $this->service(EmailLogEntryRepositoryInterface::class);
        self::assertSame($fits, $repository->getAttachmentContent($kept->getId()));
        self::assertNull($repository->getAttachmentContent($listed->getId()));
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_attachments', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testWhileAttachmentSavingIsOffTheFilesAreListedAndNoneIsSaved(): void
    {
        $this->transport($this->mailCarrying([$this->logo(), $this->pdf()]))->sendMessage();

        $entry = $this->entryOf($this->onlyNewEmailActivity());
        self::assertTrue($entry->hasContent(), 'The message itself is still saved.');
        self::assertSame([[self::LOGO_NAME, false], [self::PDF_NAME, false]], $this->savedFlags($entry));
        $this->assertNoBytesStored($entry);
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testARefusedMailReachesTheSenderAsItsOwnExceptionAndIsLoggedFailedWithTheServerAnswer(): void
    {
        $refusal = $this->refusal();

        $thrown = $this->sendCatching($this->transport($this->mail(), $refusal));

        self::assertSame($refusal, $thrown);
        $activity = $this->onlyNewEmailActivity();
        self::assertSame(Outcome::Failure, $activity->getOutcome());
        $entry = $this->entryOf($activity);
        self::assertSame(EmailStatus::Failed, $entry->getStatus());
        self::assertStringContainsString('550 mailbox unavailable', (string) $entry->getStatusMessage());
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailThatCannotBeStoredIsStillSentAndLeavesNoActivityBehind(): void
    {
        $storeFailure = new \RuntimeException('The email log table is gone.');
        $writer = $this->createMock(EntryWriter::class);
        $writer->method('add')->willThrowException($storeFailure);
        $logger = $this->recordingLogger();
        $this->useRecordingChain(['entryWriter' => $writer, 'logger' => $logger], ['logger' => $logger]);
        $mail = $this->mail();

        $this->transport($mail)->sendMessage();

        self::assertSame([$mail], $this->delivered());
        self::assertSame([['error', self::LOGGED_ERROR, $storeFailure]], $logger->records);
        $this->assertNothingLogged();
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailIsStillSentWhenItsStoreViewCannotBeResolved(): void
    {
        $storeFailure = new \RuntimeException('No store view could be resolved.');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willThrowException($storeFailure);
        $logger = $this->recordingLogger();
        $this->useRecordingChain([], ['storeManager' => $storeManager, 'logger' => $logger]);
        $mail = $this->mail();

        $this->transport($mail)->sendMessage();

        self::assertSame([$mail], $this->delivered());
        self::assertSame([['error', self::LOGGED_ERROR, $storeFailure]], $logger->records);
        $this->assertNothingLogged();
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '1', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailHeldBackBecauseEmailCommunicationsAreOffIsLoggedAsNotSent(): void
    {
        $this->transport($this->mail())->sendMessage();

        self::assertSame([], $this->delivered(), 'The store held the mail back.');
        $activity = $this->onlyNewEmailActivity();
        self::assertSame(Outcome::Denied, $activity->getOutcome());
        $entry = $this->entryOf($activity);
        self::assertSame(EmailStatus::NotSent, $entry->getStatus());
        self::assertStringContainsString('Email sending is turned off', (string) $entry->getStatusMessage());
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailAnInnerPluginRedirectedIsLoggedWithItsOriginalRecipientsAndWhereItWent(): void
    {
        $this->transport($this->mail(), null, function (EmailMessageInterface $sent): void {
            $rewriter = $this->service(MessageRewriterInterface::class);
            $rewriter->replaceRecipients($sent, RecipientHeader::To, [
                $this->service(MailAddressInterfaceFactory::class)->create(['email' => self::REDIRECTED_TO]),
            ]);
            $rewriter->replaceRecipients($sent, RecipientHeader::Cc, []);
            $rewriter->replaceRecipients($sent, RecipientHeader::Bcc, []);
            $rewriter->replaceSubject($sent, '[STAGING] ' . self::SUBJECT);
            $this->notes()->add($sent, $this->noteFactory()->redirected([self::REDIRECTED_TO], self::REDIRECT_REASON));
        })->sendMessage();

        $activity = $this->onlyNewEmailActivity();
        self::assertSame(Outcome::Success, $activity->getOutcome());
        $entry = $this->entryOf($activity);
        self::assertSame(EmailStatus::Sent, $entry->getStatus());
        self::assertSame('Jane Doe <jane@example.com>, <second@example.com>', $entry->getRecipients());
        self::assertSame('<copy@example.com>', $entry->getCc());
        self::assertSame('Hidden <hidden@example.com>', $entry->getBcc());
        self::assertSame(self::SUBJECT, $entry->getSubject());
        self::assertSame(
            'Delivered to ' . self::REDIRECTED_TO . ' instead of the recipients. ' . self::REDIRECT_REASON,
            $entry->getStatusMessage()
        );
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailAnInnerPluginHeldIsLoggedAsNotSentWithItsReason(): void
    {
        $this->transport($this->mail(), null, function (EmailMessageInterface $sent): void {
            $this->notes()->add($sent, $this->noteFactory()->held(self::HOLD_REASON));
        })->sendMessage();

        $activity = $this->onlyNewEmailActivity();
        self::assertSame(Outcome::Denied, $activity->getOutcome());
        $entry = $this->entryOf($activity);
        self::assertSame(EmailStatus::NotSent, $entry->getStatus());
        self::assertSame(self::HOLD_REASON, $entry->getStatusMessage());
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testContentTooLargeForTheStatementThatStoresItIsLoggedAsNotSavedAndTheMailIsStillSent(): void
    {
        $this->useRecordingChain(
            ['entryAssembler' => $this->assemblerUnderAPacketOf(self::ONE_MEGABYTE + 2 * strlen(self::HTML) - 1)],
            []
        );
        $mail = $this->mail();

        $this->transport($mail)->sendMessage();

        self::assertSame([$mail], $this->delivered());
        $entry = $this->entryOf($this->onlyNewEmailActivity());
        self::assertSame(EmailStatus::Sent, $entry->getStatus());
        self::assertFalse($entry->hasContent());
        self::assertNull($this->service(EmailLogEntryRepositoryInterface::class)->getContent($entry->getId()));
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_attachments', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/attachment_max_size', '10', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAFileOverAStreamThatCannotBeRewoundIsSentWholeAndLoggedAsNotSavedOfUnknownSize(): void
    {
        [$mail, $bytesToSend] = $this->mailCarryingAPdfOver($this->unrewindable(self::pdfBytes()));

        $this->transport($mail)->sendMessage();

        self::assertSame(self::pdfBytes(), $bytesToSend(), 'Every byte of the file is still there to be sent.');
        $entry = $this->entryOf($this->onlyNewEmailActivity());
        self::assertSame(
            [[self::PDF_NAME, null, false]],
            array_map(
                static fn (EmailAttachmentInterface $attachment): array => [
                    $attachment->getFileName(),
                    $attachment->getSize(),
                    $attachment->isSaved(),
                ],
                $entry->getAttachments()
            )
        );
    }

    /**
     * The recording's entry assembler, as it is built when the database server allows statements of the given size
     *
     * @param int $packetBytes
     * @return EntryAssembler
     */
    private function assemblerUnderAPacketOf(int $packetBytes): EntryAssembler
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('fetchOne')->willReturn((string) $packetBytes);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $objects = Bootstrap::getObjectManager();
        $assembler = $objects->create(EntryAssembler::class, [
            'storedValueLimit' => $objects->create(StoredValueLimit::class, [
                'resourceConnection' => $resourceConnection,
            ]),
        ]);
        self::assertInstanceOf(EntryAssembler::class, $assembler);

        return $assembler;
    }

    /**
     * The HTML mail with the invoice attached over the stream, built the way a sender on the mail's own model builds it
     *
     * A file over a stream has no bytes to hand to the rewrite port, so it is set on the mail in the model the mail
     * holds: as a part tree of the Symfony message the mail holds, or else as a part of Magento's own beside the HTML
     * part, which a mail of the older model keeps with every other part it is given.
     *
     * @param resource $stream
     * @return array{EmailMessageInterface, \Closure(): string} The mail, and what reads the file's bytes still to send
     */
    private function mailCarryingAPdfOver($stream): array
    {
        $mail = $this->mail();
        $symfonyMessage = $this->service(SymfonyMessageSource::class)->of($mail);
        if ($symfonyMessage !== null) {
            $file = new DataPart($stream, self::PDF_NAME, 'application/pdf');
            $symfonyMessage->setBody(new MixedPart(new TextPart(self::HTML, 'utf-8', 'html'), $file));

            return [$mail, static fn (): string => $file->getBody()];
        }

        $parts = $this->service(MimePartInterfaceFactory::class);
        $file = $parts->create([
            'content' => $stream,
            'type' => 'application/pdf',
            'fileName' => self::PDF_NAME,
            'disposition' => MimeInterface::DISPOSITION_ATTACHMENT,
            'encoding' => MimeInterface::ENCODING_BASE64,
            'isStream' => true,
        ]);

        return [
            $this->mailOfParts([$parts->create(['content' => self::HTML]), $file]),
            static fn (): string => $file->getRawContent(),
        ];
    }

    /**
     * A stream holding the bytes that, like a pipe or a remote file, can be read once and never rewound
     *
     * @param string $bytes
     * @return resource
     */
    private function unrewindable(string $bytes)
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertIsArray($pair);
        [$reading, $writing] = $pair;
        fwrite($writing, $bytes);
        fclose($writing);

        return $reading;
    }

    /**
     * An inline image the HTML refers to by its Content-ID
     *
     * @return MailAttachmentInterface
     */
    private function logo(): MailAttachmentInterface
    {
        return $this->file(
            self::LOGO_NAME,
            'image/png',
            self::logoBytes(),
            AttachmentDisposition::Inline,
            self::LOGO_ID
        );
    }

    /**
     * An attached invoice
     *
     * @return MailAttachmentInterface
     */
    private function pdf(): MailAttachmentInterface
    {
        return $this->file(self::PDF_NAME, 'application/pdf', self::pdfBytes());
    }

    /**
     * Binary bytes of an image, every byte value among them
     *
     * @return string
     */
    private static function logoBytes(): string
    {
        return "\x89PNG\r\n\x1a\n" . implode('', array_map('chr', range(255, 0)));
    }

    /**
     * Binary bytes of a document, every byte value among them
     *
     * @return string
     */
    private static function pdfBytes(): string
    {
        return "%PDF-1.4\n" . implode('', array_map('chr', range(0, 255))) . "\n%%EOF";
    }

    /**
     * Each file of the entry by name, with whether its bytes were saved
     *
     * @param EmailLogEntryInterface $entry
     * @return list<array{string, bool}>
     */
    private function savedFlags(EmailLogEntryInterface $entry): array
    {
        return array_map(
            static fn (EmailAttachmentInterface $file): array => [$file->getFileName(), $file->isSaved()],
            $entry->getAttachments()
        );
    }

    /**
     * @param EmailLogEntryInterface $entry
     * @return void
     */
    private function assertNoBytesStored(EmailLogEntryInterface $entry): void
    {
        $repository = $this->service(EmailLogEntryRepositoryInterface::class);
        foreach ($entry->getAttachments() as $file) {
            self::assertNull($repository->getAttachmentContent($file->getId()), $file->getFileName());
        }
    }

    /**
     * @return DeliveryNotesInterface
     */
    private function notes(): DeliveryNotesInterface
    {
        return $this->service(DeliveryNotesInterface::class);
    }

    /**
     * @return DeliveryNoteFactoryInterface
     */
    private function noteFactory(): DeliveryNoteFactoryInterface
    {
        return $this->service(DeliveryNoteFactoryInterface::class);
    }
}
