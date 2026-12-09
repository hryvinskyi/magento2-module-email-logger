<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\Mail\Address;
use Magento\Framework\Mail\AddressFactory;
use Magento\Framework\Mail\EmailMessage;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use Symfony\Component\Mime\AddressFactory as MailboxFactory;
use Symfony\Component\Mime\Part\AbstractPart;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\DataPartFactory;
use Symfony\Component\Mime\Part\Multipart\MixedPartFactory;
use Symfony\Component\Mime\Part\Multipart\RelatedPartFactory;
use Symfony\Component\Mime\Part\TextPartFactory;

/**
 * Builds a mail again from its log entry: its sender, recipients, Reply-To, subject, content, and the files whose bytes
 * were saved
 *
 * The body takes the shape a mail client expects: the content alone when no file was saved; the content beside the
 * files it shows inside a "related" part; the files attached on their own after it in a "mixed" part. Each file is
 * sent with the name, type and disposition it was logged with, and a file shown inside the content keeps the id the
 * content refers to it by. An id a mail cannot carry, one without "@", is dropped, and that file is attached on its
 * own instead.
 *
 * Sent to one other address, the mail goes to that address alone, with no Cc and no Bcc; that address is checked
 * before anything is built, because a mail drops an address it cannot carry without a word.
 */
class MessageRebuilder
{
    private const string CHARSET = 'utf-8';

    /**
     * @param MimePartInterfaceFactory $mimeParts
     * @param MimeMessageInterfaceFactory $mimeMessages
     * @param AddressFactory $addresses
     * @param EmailMessageInterfaceFactory $messages
     * @param TextPartFactory $texts
     * @param DataPartFactory $files
     * @param RelatedPartFactory $related
     * @param MixedPartFactory $mixed
     * @param MailboxFactory $mailboxes
     */
    public function __construct(
        private readonly MimePartInterfaceFactory $mimeParts,
        private readonly MimeMessageInterfaceFactory $mimeMessages,
        private readonly AddressFactory $addresses,
        private readonly EmailMessageInterfaceFactory $messages,
        private readonly TextPartFactory $texts,
        private readonly DataPartFactory $files,
        private readonly RelatedPartFactory $related,
        private readonly MixedPartFactory $mixed,
        private readonly MailboxFactory $mailboxes
    ) {
    }

    /**
     * The logged mail, ready to be handed to a transport
     *
     * @param EmailLogEntryInterface $entry
     * @param string $content The saved content
     * @param BodyType $type What kind of text the content is
     * @param array<int,string> $savedFiles The bytes of each saved file of the entry, by the file's id
     * @param string|null $recipient The one address to send the mail to in place of its own recipients
     * @return EmailMessageInterface
     * @throws UnusableAddressException When the address is not one a mail can be sent to
     */
    public function rebuild(
        EmailLogEntryInterface $entry,
        string $content,
        BodyType $type,
        array $savedFiles,
        ?string $recipient = null
    ): EmailMessageInterface {
        $to = $recipient === null ? $this->addressesOf($entry, AddressRole::To) : [$this->recipient($recipient)];
        $message = $this->messages->create([
            'body' => $this->mimeMessages->create([
                'parts' => [
                    $this->mimeParts->create([
                        'content' => $content,
                        'type' => $this->mimeType($type),
                        'charset' => self::CHARSET,
                        'encoding' => MimeInterface::ENCODING_QUOTED_PRINTABLE,
                    ]),
                ],
            ]),
            'to' => $to,
            'from' => $this->addressesOf($entry, AddressRole::From),
            'cc' => $recipient === null ? $this->addressesOf($entry, AddressRole::Cc) : [],
            'bcc' => $recipient === null ? $this->addressesOf($entry, AddressRole::Bcc) : [],
            'replyTo' => $this->addressesOf($entry, AddressRole::ReplyTo),
            'subject' => $entry->getSubject(),
        ]);
        if (!$message instanceof EmailMessage) {
            throw new \UnexpectedValueException(sprintf(
                'A logged mail can be rebuilt with its files only as a "%s"; "%s" was created.',
                EmailMessage::class,
                $message::class
            ));
        }

        $message->getSymfonyMessage()->setBody($this->body($entry, $content, $type, $savedFiles));

        return $message;
    }

    /**
     * The one address the mail is sent to, checked the way the mail itself checks it
     *
     * @param string $recipient
     * @return Address
     * @throws UnusableAddressException
     */
    private function recipient(string $recipient): Address
    {
        try {
            $this->mailboxes->create(['address' => $recipient]);
        } catch (\InvalidArgumentException $refusal) {
            throw new UnusableAddressException($recipient, $refusal);
        }

        return $this->addresses->create(['email' => $recipient, 'name' => null]);
    }

    /**
     * The addresses the logged mail named under one header, in the order they were stored
     *
     * @param EmailLogEntryInterface $entry
     * @param AddressRole $role
     * @return list<Address>
     */
    private function addressesOf(EmailLogEntryInterface $entry, AddressRole $role): array
    {
        $addresses = [];
        foreach ($entry->getAddresses() as $address) {
            if ($address->getRole() === $role) {
                $addresses[] = $this->addresses->create([
                    'email' => $address->getEmail(),
                    'name' => $address->getName(),
                ]);
            }
        }

        return $addresses;
    }

    /**
     * The body of the mail: the content, and around it the saved files
     *
     * @param EmailLogEntryInterface $entry
     * @param string $content
     * @param BodyType $type
     * @param array<int,string> $savedFiles
     * @return AbstractPart
     */
    private function body(
        EmailLogEntryInterface $entry,
        string $content,
        BodyType $type,
        array $savedFiles
    ): AbstractPart {
        $body = $this->texts->create([
            'body' => $content,
            'charset' => self::CHARSET,
            'subtype' => $type->value,
            'encoding' => MimeInterface::ENCODING_QUOTED_PRINTABLE,
        ]);
        $shown = [];
        $attached = [];
        foreach ($entry->getAttachments() as $attachment) {
            $bytes = $savedFiles[$attachment->getId()] ?? null;
            if ($bytes === null) {
                continue;
            }

            $file = $this->file($attachment, $bytes);
            if ($file->hasContentId()) {
                $shown[] = $file;
            } else {
                $attached[] = $file;
            }
        }

        if ($shown !== []) {
            $body = $this->related->create(['mainPart' => $body, 'part' => array_shift($shown), 'parts' => $shown]);
        }

        return $attached === [] ? $body : $this->mixed->create(['parts' => [$body, ...$attached]]);
    }

    /**
     * One saved file as it is sent: attached on its own, or shown inside the content under the id it was logged with
     *
     * @param EmailAttachmentInterface $attachment
     * @param string $bytes
     * @return DataPart
     */
    private function file(EmailAttachmentInterface $attachment, string $bytes): DataPart
    {
        $file = $this->files->create([
            'body' => $bytes,
            'filename' => $attachment->getFileName(),
            'contentType' => $attachment->getContentType(),
        ]);
        $contentId = $attachment->getContentId();
        if ($attachment->getDisposition() !== AttachmentDisposition::Inline || $contentId === null) {
            return $file;
        }

        try {
            $file->setContentId($contentId);
        } catch (\InvalidArgumentException) {
            return $file;
        }

        return $file->asInline();
    }

    /**
     * The MIME type of the content
     *
     * @param BodyType $type
     * @return string
     */
    private function mimeType(BodyType $type): string
    {
        return match ($type) {
            BodyType::Html => MimeInterface::TYPE_HTML,
            BodyType::Plain => MimeInterface::TYPE_TEXT,
        };
    }
}
