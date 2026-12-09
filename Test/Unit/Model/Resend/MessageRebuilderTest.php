<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Data\EmailAddress;
use Hryvinskyi\EmailLogger\Model\Data\EmailAttachment;
use Hryvinskyi\EmailLogger\Model\Data\EmailLogEntry;
use Hryvinskyi\EmailLogger\Model\Resend\MessageRebuilder;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Model\Data\MailAddress;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mime\Address as Mailbox;
use Symfony\Component\Mime\AddressFactory as MailboxFactory;
use Symfony\Component\Mime\Part\AbstractPart;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\DataPartFactory;
use Symfony\Component\Mime\Part\Multipart\MixedPart;
use Symfony\Component\Mime\Part\Multipart\MixedPartFactory;
use Symfony\Component\Mime\Part\Multipart\RelatedPart;
use Symfony\Component\Mime\Part\Multipart\RelatedPartFactory;
use Symfony\Component\Mime\Part\TextPart;
use Symfony\Component\Mime\Part\TextPartFactory;

/**
 * A logged mail is rebuilt in the shape a mail client expects: the body alone when no file of it was saved, the body
 * beside the files it shows inside a related part, and the files attached on their own after it in a mixed part
 *
 * A file is sent the way it was logged: an attached HTML page stays an attached file with its name, and a file shown
 * inside the body keeps the id the body refers to it by, unless that id is one a mail cannot carry.
 */
class MessageRebuilderTest extends TestCase
{
    /**
     * @var MimeMessageInterfaceFactory
     */
    private MimeMessageInterfaceFactory $mimeMessages;

    /**
     * @var AddressFactory
     */
    private AddressFactory $addresses;

    private const HTML = '<p>Your order has shipped.</p><img src="cid:logo@example.com">';

    /**
     * @return array<string, array{BodyType, list<array{EmailAttachmentInterface, string|null}>, string}>
     */
    public static function shapes(): array
    {
        $pdf = self::file(1, 'invoice-1001.pdf', 'application/pdf', AttachmentDisposition::Attachment);
        $logo = self::file(2, 'logo.png', 'image/png', AttachmentDisposition::Inline, 'logo@example.com');

        return [
            'files listed but none saved: the body alone' => [
                BodyType::Html,
                [[$pdf, null], [$logo, null]],
                'text/html',
            ],
            'a plain-text body with no file' => [BodyType::Plain, [], 'text/plain'],
            'a file shown inside the body: related' => [
                BodyType::Html,
                [[$logo, 'PNG']],
                'related(text/html, inline logo.png image/png <logo@example.com>)',
            ],
            'an attached file: mixed' => [
                BodyType::Html,
                [[$pdf, '%PDF']],
                'mixed(text/html, attachment invoice-1001.pdf application/pdf)',
            ],
            'a plain-text body with an attached file' => [
                BodyType::Plain,
                [[$pdf, '%PDF']],
                'mixed(text/plain, attachment invoice-1001.pdf application/pdf)',
            ],
            'both: mixed around related' => [
                BodyType::Html,
                [[$pdf, '%PDF'], [$logo, 'PNG']],
                'mixed(related(text/html, inline logo.png image/png <logo@example.com>), '
                    . 'attachment invoice-1001.pdf application/pdf)',
            ],
            'an attached HTML page stays an attached file with its name' => [
                BodyType::Html,
                [[self::file(3, 'terms.html', 'text/html', AttachmentDisposition::Attachment), '<h1>Terms</h1>']],
                'mixed(text/html, attachment terms.html text/html)',
            ],
            'a file shown inside the body with an id a mail cannot carry is attached without it' => [
                BodyType::Html,
                [[self::file(4, 'logo.png', 'image/png', AttachmentDisposition::Inline, 'logo'), 'PNG']],
                'mixed(text/html, attachment logo.png image/png)',
            ],
        ];
    }

    /**
     * @param BodyType $type
     * @param list<array{EmailAttachmentInterface, string|null}> $files Each file with its saved bytes, or null
     * @param string $shape
     */
    #[DataProvider('shapes')]
    public function testTheMailTakesTheShapeItsSavedFilesCallFor(BodyType $type, array $files, string $shape): void
    {
        $saved = [];
        foreach ($files as [$file, $bytes]) {
            if ($bytes !== null) {
                $saved[$file->getId()] = $bytes;
            }
        }

        $mail = $this->rebuilder()->rebuild(
            $this->entry(array_column($files, 0)),
            self::HTML,
            $type,
            $saved
        );

        self::assertInstanceOf(EmailMessage::class, $mail);
        $body = $mail->getSymfonyMessage()->getBody();
        self::assertInstanceOf(AbstractPart::class, $body);
        self::assertSame($shape, self::shape($body));
    }

    public function testAnAddressAMailCannotCarryIsRefusedBeforeAnythingIsSent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('qa@@example');

        $this->rebuilder()->rebuild($this->entry([]), self::HTML, BodyType::Html, [], 'qa@@example');
    }

    /**
     * The tree of parts in one line
     *
     * @param AbstractPart $part
     * @return string
     */
    private static function shape(AbstractPart $part): string
    {
        if ($part instanceof RelatedPart || $part instanceof MixedPart) {
            return sprintf(
                '%s(%s)',
                $part->getMediaSubtype(),
                implode(', ', array_map(self::shape(...), $part->getParts()))
            );
        }

        if ($part instanceof DataPart) {
            return trim(sprintf(
                '%s %s %s/%s %s',
                $part->getDisposition(),
                $part->getFilename(),
                $part->getMediaType(),
                $part->getMediaSubtype(),
                $part->hasContentId() ? '<' . $part->getContentId() . '>' : ''
            ));
        }

        return $part->getMediaType() . '/' . $part->getMediaSubtype();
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
            recipients: 'Jane Doe <jane@example.com>',
            cc: '<copy@example.com>',
            bcc: '',
            subject: 'Your order',
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: '2026-01-01 10:00:00',
            addresses: [
                new EmailAddress(AddressRole::From, new MailAddress('store@example.com', 'Store')),
                new EmailAddress(AddressRole::To, new MailAddress('jane@example.com', 'Jane Doe')),
                new EmailAddress(AddressRole::Cc, new MailAddress('copy@example.com')),
            ],
            attachments: $attachments,
            contentType: BodyType::Html
        );
    }

    /**
     * The rebuilder over factories that create the framework's and Symfony's real objects
     *
     * @return MessageRebuilder
     */
    private function rebuilder(): MessageRebuilder
    {
        $mimeParts = $this->createMock(MimePartInterfaceFactory::class);
        $mimeParts->method('create')->willReturnCallback(self::mimePart(...));
        $this->mimeMessages = $this->createMock(MimeMessageInterfaceFactory::class);
        $this->mimeMessages->method('create')->willReturnCallback(self::mimeMessage(...));
        $this->addresses = $this->createMock(AddressFactory::class);
        $this->addresses->method('create')->willReturnCallback(self::address(...));
        $messages = $this->createMock(EmailMessageInterfaceFactory::class);
        $messages->method('create')->willReturnCallback($this->emailMessage(...));
        $texts = $this->createMock(TextPartFactory::class);
        $texts->method('create')->willReturnCallback(self::textPart(...));
        $files = $this->createMock(DataPartFactory::class);
        $files->method('create')->willReturnCallback(self::dataPart(...));
        $related = $this->createMock(RelatedPartFactory::class);
        $related->method('create')->willReturnCallback(self::relatedPart(...));
        $mixed = $this->createMock(MixedPartFactory::class);
        $mixed->method('create')->willReturnCallback(self::mixedPart(...));
        $mailboxes = $this->createMock(MailboxFactory::class);
        $mailboxes->method('create')->willReturnCallback(self::mailbox(...));

        return new MessageRebuilder(
            $mimeParts,
            $this->mimeMessages,
            $this->addresses,
            $messages,
            $texts,
            $files,
            $related,
            $mixed,
            $mailboxes
        );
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

    /**
     * @param array{body: string, charset: string, subtype: string, encoding: string} $data
     * @return TextPart
     */
    private static function textPart(array $data): TextPart
    {
        return new TextPart(...$data);
    }

    /**
     * @param array{body: string, filename: string, contentType: string} $data
     * @return DataPart
     */
    private static function dataPart(array $data): DataPart
    {
        return new DataPart(...$data);
    }

    /**
     * @param array{mainPart: AbstractPart, part: AbstractPart, parts: list<AbstractPart>} $data
     * @return RelatedPart
     */
    private static function relatedPart(array $data): RelatedPart
    {
        return new RelatedPart($data['mainPart'], $data['part'], ...$data['parts']);
    }

    /**
     * @param array{parts: list<AbstractPart>} $data
     * @return MixedPart
     */
    private static function mixedPart(array $data): MixedPart
    {
        return new MixedPart(...$data['parts']);
    }

    /**
     * @param array{address: string} $data
     * @return Mailbox
     */
    private static function mailbox(array $data): Mailbox
    {
        return new Mailbox(...$data);
    }
}
