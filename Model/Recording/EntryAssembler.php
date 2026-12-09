<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Recording;

use Hryvinskyi\EmailLogger\Api\ConfigInterface;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Message\AddressDisplay;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailLogger\Model\Storage\NewAttachment;
use Hryvinskyi\EmailLogger\Model\Storage\NewAttachmentFactory;
use Hryvinskyi\EmailLogger\Model\Storage\NewEntry;
use Hryvinskyi\EmailLogger\Model\Storage\NewEntryFactory;
use Hryvinskyi\EmailLogger\Model\Storage\StoredValueLimit;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailSnapshotInterface;

/**
 * Builds the entry a mail is stored as from the mail as it was read: its addresses, shown and one by one under the
 * header that named them (From, To, Cc, Bcc and Reply-To, in that order), its subject, its body when the store view
 * keeps content, its files, how sending ended and when it began, in UTC, and the logged mail it resends, if any
 *
 * The body is kept only when the store view keeps content and the body is at most the largest value its column and
 * the database server allow; otherwise the entry has no content, as one logged while saving content was off.
 *
 * Every file is listed with its name, type and size, the size unknown when its bytes were not read. Its bytes are kept
 * only when they were read, the store view keeps both content and files, and the file is at most the largest size the
 * settings and the database server allow; otherwise the file is listed as not saved.
 */
class EntryAssembler
{
    private const string SENT_AT_FORMAT = 'Y-m-d H:i:s';

    /**
     * @param ConfigInterface $config
     * @param AddressDisplay $addressDisplay
     * @param EmailAddressInterfaceFactory $addressFactory
     * @param NewEntryFactory $newEntryFactory
     * @param NewAttachmentFactory $newAttachmentFactory
     * @param StoredValueLimit $storedValueLimit
     */
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly AddressDisplay $addressDisplay,
        private readonly EmailAddressInterfaceFactory $addressFactory,
        private readonly NewEntryFactory $newEntryFactory,
        private readonly NewAttachmentFactory $newAttachmentFactory,
        private readonly StoredValueLimit $storedValueLimit
    ) {
    }

    /**
     * The entry of the mail
     *
     * @param MailSnapshotInterface $mail The mail as it was before it was sent
     * @param int $storeId The store view the mail was sent from
     * @param EmailStatus $status
     * @param string|null $reason Why the mail failed, was held back or went elsewhere, kept whole
     * @param int $startedAtMs When sending began, in milliseconds since the Unix epoch
     * @param int|null $resentFromEntryId The logged mail this one resends, or null when it is no resend
     * @return NewEntry
     */
    public function assemble(
        MailSnapshotInterface $mail,
        int $storeId,
        EmailStatus $status,
        ?string $reason,
        int $startedAtMs,
        ?int $resentFromEntryId = null
    ): NewEntry {
        $body = $this->keptBody($mail, $storeId);

        return $this->newEntryFactory->create([
            'sender' => $this->addressDisplay->format($mail->getFrom()),
            'recipients' => $this->addressDisplay->format($mail->getTo()),
            'cc' => $this->addressDisplay->format($mail->getCc()),
            'bcc' => $this->addressDisplay->format($mail->getBcc()),
            'subject' => $mail->getSubject(),
            'content' => $body?->getContent(),
            'storeId' => $storeId,
            'status' => $status,
            'statusMessage' => $reason,
            'sentAt' => gmdate(self::SENT_AT_FORMAT, intdiv($startedAtMs, 1000)),
            'addresses' => [
                ...$this->withRole($mail->getFrom(), AddressRole::From),
                ...$this->withRole($mail->getTo(), AddressRole::To),
                ...$this->withRole($mail->getCc(), AddressRole::Cc),
                ...$this->withRole($mail->getBcc(), AddressRole::Bcc),
                ...$this->withRole($mail->getReplyTo(), AddressRole::ReplyTo),
            ],
            'attachments' => $this->attachments($mail->getAttachments(), $storeId),
            'contentType' => $body?->getType(),
            'resentFromEntryId' => $resentFromEntryId,
        ]);
    }

    /**
     * The body of the mail to keep, or null when the store view keeps no content or the body is too large to store
     *
     * @param MailSnapshotInterface $mail
     * @param int $storeId
     * @return MailBodyInterface|null
     */
    private function keptBody(MailSnapshotInterface $mail, int $storeId): ?MailBodyInterface
    {
        $body = $this->config->savesContent($storeId) ? $mail->getBody() : null;
        if ($body === null) {
            return null;
        }

        return strlen($body->getContent()) <= $this->storedValueLimit->bytes(EntryTable::CONTENT_MAX_LENGTH)
            ? $body
            : null;
    }

    /**
     * The files of the mail, each with its bytes when they are kept
     *
     * @param list<MailAttachmentInterface> $attachments
     * @param int $storeId
     * @return list<NewAttachment>
     */
    private function attachments(array $attachments, int $storeId): array
    {
        if ($attachments === []) {
            return [];
        }

        $largestKept = $this->largestKeptFile($storeId);

        return array_map(
            fn (MailAttachmentInterface $attachment): NewAttachment => $this->newAttachmentFactory->create([
                'fileName' => $attachment->getFileName(),
                'contentType' => $attachment->getContentType(),
                'disposition' => $attachment->getDisposition(),
                'size' => $attachment->getSize(),
                'content' => $this->keptBytes($attachment, $largestKept),
                'contentId' => $attachment->getContentId(),
            ]),
            $attachments
        );
    }

    /**
     * The bytes of the file to keep, or null when they were not read or are larger than the largest kept
     *
     * @param MailAttachmentInterface $attachment
     * @param int|null $largestKept Null when the store view keeps no file
     * @return string|null
     */
    private function keptBytes(MailAttachmentInterface $attachment, ?int $largestKept): ?string
    {
        $size = $attachment->getSize();

        return $largestKept !== null && $size !== null && $size <= $largestKept ? $attachment->getContent() : null;
    }

    /**
     * The largest file whose bytes the store view keeps, or null when it keeps none
     *
     * @param int $storeId
     * @return int|null
     */
    private function largestKeptFile(int $storeId): ?int
    {
        if (!$this->config->savesContent($storeId) || !$this->config->savesAttachments($storeId)) {
            return null;
        }

        return $this->storedValueLimit->bytes($this->config->getAttachmentMaxBytes($storeId));
    }

    /**
     * The addresses of one header, each under that header's role
     *
     * @param list<MailAddressInterface> $addresses
     * @param AddressRole $role
     * @return list<EmailAddressInterface>
     */
    private function withRole(array $addresses, AddressRole $role): array
    {
        return array_map(
            fn (MailAddressInterface $address): EmailAddressInterface => $this->addressFactory->create([
                'role' => $role,
                'address' => $address,
            ]),
            $addresses
        );
    }
}
