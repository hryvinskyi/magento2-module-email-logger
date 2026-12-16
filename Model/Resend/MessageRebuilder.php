<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\RecipientHeader;
use Hryvinskyi\EmailTransport\Api\MessageRewriterInterface;
use Hryvinskyi\EmailTransport\Exception\UnsupportedMessageException;
use Magento\Framework\Mail\Address;
use Magento\Framework\Mail\AddressFactory;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePartInterfaceFactory;

/**
 * Builds a mail again from its log entry: its sender, recipients, Reply-To, subject, content, and the files whose bytes
 * were saved
 *
 * The mail is built with Magento's own factories, with the content as its one part. The content and the saved files
 * are then written as its whole body through the rewrite port, which builds the body in the mail model of the store,
 * so this class names no class of a mail library. The body takes the shape the port gives every body: the content
 * alone when no file was saved; the content beside the files it shows inside a "related" part; the files attached on
 * their own after it in a "mixed" part. Each saved file is handed over with the name, type, disposition and content id
 * it was logged with; the port shows a file inside the content only when it is inline and its id is one a mail can
 * carry, one with "@", and attaches it on its own otherwise. A file whose bytes were not saved is left out.
 *
 * Sent to one other address, the mail is built with that address as its only To and no Cc or Bcc, so a mail logged
 * without a To can be sent to one all the same. Magento refuses some addresses while it builds the mail; sent to one
 * other address, that refusal is the address's, since the logged sender and Reply-To passed the same check when the
 * mail was first sent. Sent to its own recipients, the refusal reaches the caller as it was thrown. A mail drops an
 * address it cannot carry without a word, so the address is then written as the To through the port, whose mail
 * library refuses an address it cannot carry. The body is written first: the port refuses a mail it cannot rewrite
 * with the same exception as an address, so only a refusal that comes once the body is written is about the address.
 */
class MessageRebuilder
{
    private const CHARSET = 'utf-8';

    /**
     * @param MimePartInterfaceFactory $mimeParts
     * @param MimeMessageInterfaceFactory $mimeMessages
     * @param AddressFactory $addresses
     * @param EmailMessageInterfaceFactory $messages
     * @param MessageRewriterInterface $rewriter
     * @param MailBodyInterfaceFactory $bodies
     * @param MailAttachmentInterfaceFactory $files
     * @param MailAddressInterfaceFactory $mailAddresses
     */
    public function __construct(
        private readonly MimePartInterfaceFactory $mimeParts,
        private readonly MimeMessageInterfaceFactory $mimeMessages,
        private readonly AddressFactory $addresses,
        private readonly EmailMessageInterfaceFactory $messages,
        private readonly MessageRewriterInterface $rewriter,
        private readonly MailBodyInterfaceFactory $bodies,
        private readonly MailAttachmentInterfaceFactory $files,
        private readonly MailAddressInterfaceFactory $mailAddresses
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
     * @throws UnusableAddressException When the one other address is not one a mail can be sent to
     * @throws UnsupportedMessageException When the store cannot rewrite the mail; its text says why
     * @throws \InvalidArgumentException When Magento refuses an address of a mail sent to its own recipients
     */
    public function rebuild(
        EmailLogEntryInterface $entry,
        string $content,
        BodyType $type,
        array $savedFiles,
        ?string $recipient = null
    ): EmailMessageInterface {
        $message = $this->build($entry, $content, $type, $recipient);
        $this->rewriter->replaceBody(
            $message,
            $this->bodies->create(['content' => $content, 'type' => $type]),
            $this->savedFilesOf($entry, $savedFiles)
        );
        if ($recipient !== null) {
            $this->sendTo($message, $recipient);
        }

        return $message;
    }

    /**
     * The mail built by Magento with the logged sender, Reply-To, subject and recipients, or the one other address
     *
     * The content is its one part until the body is written through the port.
     *
     * @param EmailLogEntryInterface $entry
     * @param string $content
     * @param BodyType $type
     * @param string|null $recipient
     * @return EmailMessageInterface
     * @throws UnusableAddressException When Magento refuses an address of a mail sent to one other address
     * @throws \InvalidArgumentException When Magento refuses an address of a mail sent to its own recipients
     */
    private function build(
        EmailLogEntryInterface $entry,
        string $content,
        BodyType $type,
        ?string $recipient
    ): EmailMessageInterface {
        try {
            return $this->messages->create([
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
                'to' => $recipient === null
                    ? $this->addressesOf($entry, AddressRole::To)
                    : [$this->addresses->create(['email' => $recipient, 'name' => null])],
                'from' => $this->addressesOf($entry, AddressRole::From),
                'cc' => $recipient === null ? $this->addressesOf($entry, AddressRole::Cc) : [],
                'bcc' => $recipient === null ? $this->addressesOf($entry, AddressRole::Bcc) : [],
                'replyTo' => $this->addressesOf($entry, AddressRole::ReplyTo),
                'subject' => $entry->getSubject(),
            ]);
        } catch (\InvalidArgumentException $refusal) {
            if ($recipient === null) {
                throw $refusal;
            }

            throw new UnusableAddressException($recipient, $refusal);
        }
    }

    /**
     * Make the one address the To of the mail, as the mail library writes it
     *
     * @param EmailMessageInterface $message
     * @param string $recipient
     * @return void
     * @throws UnusableAddressException When the address is empty or the mail library refuses it
     */
    private function sendTo(EmailMessageInterface $message, string $recipient): void
    {
        try {
            $this->rewriter->replaceRecipients(
                $message,
                RecipientHeader::To,
                [$this->mailAddresses->create(['email' => $recipient, 'name' => null])]
            );
        } catch (UnsupportedMessageException | \InvalidArgumentException $refusal) {
            throw new UnusableAddressException($recipient, $refusal);
        }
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
     * Each file of the logged mail whose bytes were saved, as it was logged, in the order it was logged
     *
     * @param EmailLogEntryInterface $entry
     * @param array<int,string> $savedFiles
     * @return list<MailAttachmentInterface>
     */
    private function savedFilesOf(EmailLogEntryInterface $entry, array $savedFiles): array
    {
        $files = [];
        foreach ($entry->getAttachments() as $attachment) {
            $bytes = $savedFiles[$attachment->getId()] ?? null;
            if ($bytes === null) {
                continue;
            }

            $files[] = $this->files->create([
                'fileName' => $attachment->getFileName(),
                'contentType' => $attachment->getContentType(),
                'disposition' => $attachment->getDisposition(),
                'content' => $bytes,
                'contentId' => $attachment->getContentId(),
            ]);
        }

        return $files;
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
