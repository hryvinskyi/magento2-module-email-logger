<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

use Hryvinskyi\EmailTransport\Api\Data\BodyType;

/**
 * One logged mail, as it is read back
 *
 * The message body and the bytes of its files are not part of the entry: they can be megabytes long and most readers
 * never show them. They are read on their own through EmailLogEntryRepositoryInterface::getContent() and
 * getAttachmentContent(), by a reader that may see them.
 *
 * @api
 */
interface EmailLogEntryInterface
{
    /**
     * The logged mail's id
     *
     * @return int
     */
    public function getId(): int;

    /**
     * The activity the mail is journaled as, or null when the journal recorded none
     *
     * @return int|null
     */
    public function getActivityId(): ?int;

    /**
     * The operation the mail was sent in, or null when the journal recorded none
     *
     * @return string|null
     */
    public function getCorrelationId(): ?string;

    /**
     * The sender, shown as "Name <address>"
     *
     * @return string
     */
    public function getSender(): string;

    /**
     * The To recipients, shown as "Name <address>, …"; an empty string when there were none
     *
     * @return string
     */
    public function getRecipients(): string;

    /**
     * The Cc recipients, shown as "Name <address>, …"; an empty string when there were none
     *
     * @return string
     */
    public function getCc(): string;

    /**
     * The Bcc recipients, shown as "Name <address>, …"; an empty string when there were none
     *
     * @return string
     */
    public function getBcc(): string;

    /**
     * The mail's subject line
     *
     * @return string
     */
    public function getSubject(): string;

    /**
     * Whether the mail's content was saved
     *
     * @return bool
     */
    public function hasContent(): bool;

    /**
     * What kind of text the saved content is; null exactly when no content was saved
     *
     * @return BodyType|null
     */
    public function getContentType(): ?BodyType;

    /**
     * The store view the mail was sent from; 0 for the admin and for processes outside any store view
     *
     * @return int
     */
    public function getStoreId(): int;

    /**
     * How sending the mail ended
     *
     * @return EmailStatus
     */
    public function getStatus(): EmailStatus;

    /**
     * Why the mail failed or was not sent; null for a mail that went out
     *
     * @return string|null
     */
    public function getStatusMessage(): ?string;

    /**
     * When the mail was sent, in UTC, as "Y-m-d H:i:s"
     *
     * @return string
     */
    public function getSentAt(): string;

    /**
     * Every address the mail named, in the order they were stored
     *
     * @return list<EmailAddressInterface>
     */
    public function getAddresses(): array;

    /**
     * Every file the mail carried, in the order the mail held them, whether or not their bytes were saved
     *
     * @return list<EmailAttachmentInterface>
     */
    public function getAttachments(): array;

    /**
     * The logged mail this mail is a resend of
     *
     * @return int|null Null when the mail is no resend, or when the mail it resent is no longer logged
     */
    public function getResentFromEntryId(): ?int;
}
