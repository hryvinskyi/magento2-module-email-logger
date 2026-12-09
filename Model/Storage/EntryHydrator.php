<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;

/**
 * Turns stored rows into logged mails
 *
 * A copy list stored as NULL, as mails logged before every column was filled have it, reads as an empty list. A
 * status, content type, address role or file disposition outside its closed set is refused with the stored value named,
 * never guessed.
 */
class EntryHydrator
{
    /**
     * Column the reader selects in place of the content: whether the row has any
     */
    public const string HAS_CONTENT = 'has_content';

    /**
     * Column the reader selects in place of a file's bytes: whether the row has any
     */
    public const string IS_SAVED = 'is_saved';

    /**
     * @param EmailLogEntryInterfaceFactory $entryFactory
     * @param EmailAddressInterfaceFactory $addressFactory
     * @param MailAddressInterfaceFactory $mailAddressFactory
     * @param EmailAttachmentInterfaceFactory $attachmentFactory
     */
    public function __construct(
        private readonly EmailLogEntryInterfaceFactory $entryFactory,
        private readonly EmailAddressInterfaceFactory $addressFactory,
        private readonly MailAddressInterfaceFactory $mailAddressFactory,
        private readonly EmailAttachmentInterfaceFactory $attachmentFactory
    ) {
    }

    /**
     * One logged mail from its row, its addresses and its files
     *
     * @param array<string,mixed> $row
     * @param list<EmailAddressInterface> $addresses
     * @param list<EmailAttachmentInterface> $attachments
     * @return EmailLogEntryInterface
     * @throws \UnexpectedValueException When the row holds a status or content type outside its set
     */
    public function entry(array $row, array $addresses, array $attachments): EmailLogEntryInterface
    {
        $status = $this->text($row, EntryTable::STATUS);
        $hasContent = (bool) $this->number($row, self::HAS_CONTENT);

        return $this->entryFactory->create([
            'id' => (int) $this->number($row, EntryTable::ID),
            'activityId' => $this->number($row, EntryTable::ACTIVITY_ID),
            'correlationId' => $this->nullableText($row, EntryTable::CORRELATION_ID),
            'sender' => $this->text($row, EntryTable::SENDER),
            'recipients' => $this->text($row, EntryTable::RECIPIENTS),
            'cc' => $this->text($row, EntryTable::CC),
            'bcc' => $this->text($row, EntryTable::BCC),
            'subject' => $this->text($row, EntryTable::SUBJECT),
            'storeId' => (int) $this->number($row, EntryTable::STORE_ID),
            'status' => EmailStatus::tryFrom($status)
                ?? throw new \UnexpectedValueException(sprintf('Unknown email status "%s".', $status)),
            'statusMessage' => $this->nullableText($row, EntryTable::STATUS_MESSAGE),
            'sentAt' => $this->text($row, EntryTable::SENT_AT),
            'addresses' => $addresses,
            'attachments' => $attachments,
            'contentType' => $hasContent ? $this->contentType($row) : null,
            'resentFromEntryId' => $this->number($row, EntryTable::RESENT_FROM_ID),
        ]);
    }

    /**
     * One address from its row
     *
     * @param array<string,mixed> $row
     * @return EmailAddressInterface
     * @throws \UnexpectedValueException When the row holds a role outside its set
     */
    public function address(array $row): EmailAddressInterface
    {
        $role = $this->text($row, EntryTable::ADDRESS_ROLE);

        return $this->addressFactory->create([
            'role' => AddressRole::tryFrom($role)
                ?? throw new \UnexpectedValueException(sprintf('Unknown address role "%s".', $role)),
            'address' => $this->mailAddressFactory->create([
                'email' => $this->text($row, EntryTable::ADDRESS_EMAIL),
                'name' => $this->nullableText($row, EntryTable::ADDRESS_NAME),
            ]),
        ]);
    }

    /**
     * One file from its row, read without its bytes
     *
     * @param array<string,mixed> $row
     * @return EmailAttachmentInterface
     * @throws \UnexpectedValueException When the row holds a disposition outside its set
     */
    public function attachment(array $row): EmailAttachmentInterface
    {
        $disposition = $this->text($row, EntryTable::ATTACHMENT_DISPOSITION);

        return $this->attachmentFactory->create([
            'id' => (int) $this->number($row, EntryTable::ATTACHMENT_ID),
            'fileName' => $this->text($row, EntryTable::ATTACHMENT_FILE_NAME),
            'contentType' => $this->text($row, EntryTable::ATTACHMENT_CONTENT_TYPE),
            'disposition' => AttachmentDisposition::tryFrom($disposition)
                ?? throw new \UnexpectedValueException(sprintf('Unknown file disposition "%s".', $disposition)),
            'size' => $this->number($row, EntryTable::ATTACHMENT_SIZE),
            'saved' => (bool) $this->number($row, self::IS_SAVED),
            'contentId' => $this->nullableText($row, EntryTable::ATTACHMENT_CONTENT_ID),
        ]);
    }

    /**
     * The type of a row's saved content
     *
     * @param array<string,mixed> $row
     * @return BodyType
     * @throws \UnexpectedValueException When the saved content has no known content type
     */
    private function contentType(array $row): BodyType
    {
        $type = $this->text($row, EntryTable::CONTENT_TYPE);

        return BodyType::tryFrom($type)
            ?? throw new \UnexpectedValueException(sprintf('Unknown content type "%s" of saved content.', $type));
    }

    /**
     * A text column; NULL reads as an empty string
     *
     * @param array<string,mixed> $row
     * @param string $column
     * @return string
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A text column that may hold no value
     *
     * @param array<string,mixed> $row
     * @param string $column
     * @return string|null
     */
    private function nullableText(array $row, string $column): ?string
    {
        $value = $row[$column] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * A number column that may hold no value
     *
     * @param array<string,mixed> $row
     * @param string $column
     * @return int|null
     */
    private function number(array $row, string $column): ?int
    {
        $value = $row[$column] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
