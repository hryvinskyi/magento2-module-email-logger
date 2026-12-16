<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Data\EmailAddress;
use Hryvinskyi\EmailLogger\Model\Data\EmailAttachment;
use Hryvinskyi\EmailLogger\Model\Data\EmailLogEntry;
use Hryvinskyi\EmailLogger\Model\Resend\MessageRebuilder;
use Hryvinskyi\EmailLogger\Model\Resend\UnusableAddressException;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterfaceFactory;
use Hryvinskyi\EmailTransport\Exception\UnsupportedMessageException;
use Hryvinskyi\EmailTransport\Model\Data\MailAddress;
use Hryvinskyi\EmailTransport\Model\Data\MailAttachment;
use Hryvinskyi\EmailTransport\Model\Data\MailBody;
use Magento\Framework\Mail\Address;
use Magento\Framework\Mail\AddressFactory;
use Magento\Framework\Mail\EmailMessage;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeMessage;
use Magento\Framework\Mail\MimeMessageInterface;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePart;
use Magento\Framework\Mail\MimePartInterface;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A logged mail is built again with its own sender, recipients, Reply-To and subject, and its content and saved files
 * are written as its body through the rewrite port; sent to one other address, it goes to that address alone
 *
 * The shape the body takes around its files is the port's rule and is proven where the port is implemented.
 */
class MessageRebuilderTest extends TestCase
{
    private const HTML = '<p>Your order has shipped.</p><img src="cid:logo@example.com">';

    /**
     * @var MimeMessageInterfaceFactory
     */
    private MimeMessageInterfaceFactory $mimeMessages;

    /**
     * @var AddressFactory
     */
    private AddressFactory $addresses;

    public function testTheMailCarriesTheLoggedAddressesUnderTheirOwnHeadersWithItsSubjectAndContent(): void
    {
        $rewriter = new RecordingMessageRewriter();

        $mail = $this->rebuilder($rewriter)->rebuild($this->entry([]), 'Your order has shipped.', BodyType::Plain, []);

        self::assertSame([['store@example.com', 'Store']], self::pairs($mail->getFrom()));
        self::assertSame(
            [['jane@example.com', 'Jane Doe'], ['second@example.com', null]],
            self::pairs($mail->getTo())
        );
        self::assertSame([['copy@example.com', null]], self::pairs($mail->getCc()));
        self::assertSame([['hidden@example.com', 'Hidden']], self::pairs($mail->getBcc()));
        self::assertSame([['support@example.com', 'Support']], self::pairs($mail->getReplyTo()));
        self::assertSame('Your order', $mail->getSubject());
        self::assertSame($mail, $rewriter->bodyWrittenTo, 'The body is written to the mail that is handed back.');
        self::assertNotNull($rewriter->body);
        self::assertSame(
            ['Your order has shipped.', BodyType::Plain],
            [$rewriter->body->getContent(), $rewriter->body->getType()]
        );
        self::assertSame([], $rewriter->files);
    }

    public function testOnlyTheSavedFilesAreWrittenEachAsItWasLoggedWithItsBytes(): void
    {
        $rewriter = new RecordingMessageRewriter();
        $logo = self::file(2, 'logo.png', 'image/png', AttachmentDisposition::Inline, 'logo@example.com');
        $notSaved = self::file(3, 'terms.pdf', 'application/pdf', AttachmentDisposition::Attachment);
        $pdf = self::file(4, 'invoice-1001.pdf', 'application/pdf', AttachmentDisposition::Attachment);

        $this->rebuilder($rewriter)->rebuild(
            $this->entry([$logo, $notSaved, $pdf]),
            self::HTML,
            BodyType::Html,
            [4 => '%PDF', 2 => 'PNG']
        );

        self::assertNotNull($rewriter->body);
        self::assertSame([self::HTML, BodyType::Html], [$rewriter->body->getContent(), $rewriter->body->getType()]);
        self::assertSame(
            [
                ['logo.png', 'image/png', AttachmentDisposition::Inline, 'logo@example.com', 'PNG'],
                ['invoice-1001.pdf', 'application/pdf', AttachmentDisposition::Attachment, null, '%PDF'],
            ],
            array_map(
                static fn (MailAttachmentInterface $file): array => [
                    $file->getFileName(),
                    $file->getContentType(),
                    $file->getDisposition(),
                    $file->getContentId(),
                    $file->getContent(),
                ],
                $rewriter->files
            )
        );
    }

    public function testAMailSentToOneOtherAddressGoesToThatAddressAloneWithNoCopies(): void
    {
        $rewriter = new RecordingMessageRewriter();

        $mail = $this->rebuilder($rewriter)
            ->rebuild($this->entry([]), self::HTML, BodyType::Html, [], 'qa@example.com');

        self::assertSame([['qa@example.com', null]], self::pairs($mail->getTo()));
        self::assertSame([], self::pairs($mail->getCc()));
        self::assertSame([], self::pairs($mail->getBcc()));
        self::assertSame(
            ['To' => [['qa@example.com', null]]],
            array_map(self::pairs(...), $rewriter->recipients),
            'The address is written through the port, whose mail library checks it.'
        );
    }

    public function testAnAddressTheMailLibraryRefusesIsReportedAsAnAddressAMailCannotBeSentTo(): void
    {
        $refusal = new UnsupportedMessageException(__('The mail refuses the address of a new recipient.'));

        try {
            $this->rebuilder(new RecordingMessageRewriter(null, $refusal))
                ->rebuild($this->entry([]), self::HTML, BodyType::Html, [], 'new@@example.com');
            self::fail('The address was not refused.');
        } catch (UnusableAddressException $refused) {
            self::assertSame('new@@example.com', $refused->getAddress());
            self::assertSame($refusal, $refused->getPrevious());
        }
    }

    public function testAnAddressRefusedWhileTheMailIsBuiltIsReportedAsAnAddressAMailCannotBeSentTo(): void
    {
        $rewriter = new RecordingMessageRewriter();
        $refusal = new \InvalidArgumentException('The address must not hold an encoded word with a space.');

        try {
            $this->rebuilder($rewriter, $refusal)
                ->rebuild($this->entry([]), self::HTML, BodyType::Html, [], '=?utf-8?Q?Jane_Doe?=@example.com');
            self::fail('The address was not refused.');
        } catch (\InvalidArgumentException $refused) {
            self::assertInstanceOf(UnusableAddressException::class, $refused);
            self::assertSame('=?utf-8?Q?Jane_Doe?=@example.com', $refused->getAddress());
            self::assertSame($refusal, $refused->getPrevious());
            self::assertSame([], $rewriter->writes, 'Nothing is written through the port.');
        }
    }

    public function testARefusalWhileTheMailIsBuiltForItsOwnRecipientsIsNotTakenForARefusedAddress(): void
    {
        $refusal = new \InvalidArgumentException('The address must not hold an encoded word with a space.');

        try {
            $this->rebuilder(new RecordingMessageRewriter(), $refusal)
                ->rebuild($this->entry([]), self::HTML, BodyType::Html, []);
            self::fail('The refusal did not reach the caller.');
        } catch (\InvalidArgumentException $refused) {
            self::assertSame($refusal, $refused);
        }
    }

    public function testAnEmptyAddressIsReportedAsAnAddressAMailCannotBeSentTo(): void
    {
        try {
            $this->rebuilder(new RecordingMessageRewriter())
                ->rebuild($this->entry([]), self::HTML, BodyType::Html, [], '');
            self::fail('The empty address was not refused.');
        } catch (UnusableAddressException $refused) {
            self::assertSame('', $refused->getAddress());
        }
    }

    public function testAMailNoAdapterCanRewriteIsRefusedAsSuchEvenWhenSentToAnotherAddress(): void
    {
        $refusal = new UnsupportedMessageException(__('This email cannot be rewritten.'));

        try {
            $this->rebuilder(new RecordingMessageRewriter($refusal, $refusal))
                ->rebuild($this->entry([]), self::HTML, BodyType::Html, [], 'qa@example.com');
            self::fail('The mail was not refused.');
        } catch (UnsupportedMessageException $refused) {
            self::assertSame($refusal, $refused);
        }
    }

    /**
     * Each address as its email and display name, a blank name read as none
     *
     * @param array<Address|MailAddressInterface>|null $addresses
     * @return list<array{string, string|null}>
     */
    private static function pairs(?array $addresses): array
    {
        return array_values(array_map(
            static fn (Address|MailAddressInterface $address): array => [
                (string) $address->getEmail(),
                $address->getName() === '' ? null : $address->getName(),
            ],
            $addresses ?? []
        ));
    }

    /**
     * @param int $id
     * @param string $fileName
     * @param string $contentType
     * @param AttachmentDisposition $disposition
     * @param string|null $contentId
     * @return EmailAttachmentInterface
     */
    private static function file(
        int $id,
        string $fileName,
        string $contentType,
        AttachmentDisposition $disposition,
        ?string $contentId = null
    ): EmailAttachmentInterface {
        return new EmailAttachment($id, $fileName, $contentType, $disposition, 3, true, $contentId);
    }

    /**
     * A logged mail with an address of every role and the given files
     *
     * @param list<EmailAttachmentInterface> $attachments
     * @return EmailLogEntry
     */
    private function entry(array $attachments): EmailLogEntry
    {
        return new EmailLogEntry(
            id: 7,
            activityId: 70,
            correlationId: null,
            sender: 'Store <store@example.com>',
            recipients: 'Jane Doe <jane@example.com>, <second@example.com>',
            cc: '<copy@example.com>',
            bcc: 'Hidden <hidden@example.com>',
            subject: 'Your order',
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: '2026-01-01 10:00:00',
            addresses: array_map(
                static fn (array $address): EmailAddressInterface => new EmailAddress(
                    $address[0],
                    new MailAddress($address[1], $address[2])
                ),
                [
                    [AddressRole::From, 'store@example.com', 'Store'],
                    [AddressRole::To, 'jane@example.com', 'Jane Doe'],
                    [AddressRole::To, 'second@example.com', null],
                    [AddressRole::Cc, 'copy@example.com', null],
                    [AddressRole::Bcc, 'hidden@example.com', 'Hidden'],
                    [AddressRole::ReplyTo, 'support@example.com', 'Support'],
                ]
            ),
            attachments: $attachments,
            contentType: BodyType::Html
        );
    }

    /**
     * The rebuilder over the given rewriter and factories that create the framework's real mail objects
     *
     * @param RecordingMessageRewriter $rewriter
     * @param \InvalidArgumentException|null $buildRefusal Thrown in place of building the mail, as Magento refuses an
     *     address it cannot write
     * @return MessageRebuilder
     */
    private function rebuilder(
        RecordingMessageRewriter $rewriter,
        ?\InvalidArgumentException $buildRefusal = null
    ): MessageRebuilder {
        $mimeParts = $this->createMock(MimePartInterfaceFactory::class);
        $mimeParts->method('create')->willReturnCallback(self::mimePart(...));
        $this->mimeMessages = $this->createMock(MimeMessageInterfaceFactory::class);
        $this->mimeMessages->method('create')->willReturnCallback(self::mimeMessage(...));
        $this->addresses = $this->createMock(AddressFactory::class);
        $this->addresses->method('create')->willReturnCallback(self::address(...));
        $messages = $this->createMock(EmailMessageInterfaceFactory::class);
        if ($buildRefusal === null) {
            $messages->method('create')->willReturnCallback($this->emailMessage(...));
        } else {
            $messages->method('create')->willThrowException($buildRefusal);
        }
        $bodies = $this->createMock(MailBodyInterfaceFactory::class);
        $bodies->method('create')->willReturnCallback(self::mailBody(...));
        $files = $this->createMock(MailAttachmentInterfaceFactory::class);
        $files->method('create')->willReturnCallback(self::mailAttachment(...));
        $mailAddresses = $this->createMock(MailAddressInterfaceFactory::class);
        $mailAddresses->method('create')->willReturnCallback(self::mailAddress(...));

        return new MessageRebuilder(
            $mimeParts,
            $this->mimeMessages,
            $this->addresses,
            $messages,
            $rewriter,
            $bodies,
            $files,
            $mailAddresses
        );
    }

    /**
     * @param array{content: string, type: BodyType} $data
     * @return MailBody
     */
    private static function mailBody(array $data): MailBody
    {
        return new MailBody(...$data);
    }

    /**
     * @param array{fileName: string, contentType: string, disposition: AttachmentDisposition, content: string,
     *     contentId: string|null} $data
     * @return MailAttachment
     */
    private static function mailAttachment(array $data): MailAttachment
    {
        return new MailAttachment(...$data);
    }

    /**
     * @param array{email: string, name: string|null} $data
     * @return MailAddress
     */
    private static function mailAddress(array $data): MailAddress
    {
        return new MailAddress(...$data);
    }

    /**
     * @param array{content: string, type: string, charset: string, encoding: string} $data
     * @return MimePartInterface
     */
    private static function mimePart(array $data): MimePartInterface
    {
        return new MimePart(...$data);
    }

    /**
     * @param array{parts: list<MimePartInterface>} $data
     * @return MimeMessageInterface
     */
    private static function mimeMessage(array $data): MimeMessageInterface
    {
        return new MimeMessage($data['parts']);
    }

    /**
     * @param array{email: string, name: string|null} $data
     * @return Address
     */
    private static function address(array $data): Address
    {
        return new Address(...$data);
    }

    /**
     * @param array{body: MimeMessageInterface, to: list<Address>, from: list<Address>, cc: list<Address>,
     *     bcc: list<Address>, replyTo: list<Address>, subject: string} $data
     * @return EmailMessageInterface
     */
    private function emailMessage(array $data): EmailMessageInterface
    {
        return new EmailMessage(...$data + [
            'mimeMessageFactory' => $this->mimeMessages,
            'addressFactory' => $this->addresses,
            'logger' => new NullLogger(),
        ]);
    }
}
