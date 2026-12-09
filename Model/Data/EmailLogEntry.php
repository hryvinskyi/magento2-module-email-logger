<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Data;

use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;

/**
 * A logged mail as it is read back, created through its generated factory
 *
 * A mail has saved content exactly when it has a content type, so the two can never disagree.
 */
class EmailLogEntry implements EmailLogEntryInterface
{
    /**
     * @param int $id
     * @param int|null $activityId
     * @param string|null $correlationId
     * @param string $sender
     * @param string $recipients
     * @param string $cc
     * @param string $bcc
     * @param string $subject
     * @param int $storeId
     * @param EmailStatus $status
     * @param string|null $statusMessage
     * @param string $sentAt
     * @param list<EmailAddressInterface> $addresses
     * @param list<EmailAttachmentInterface> $attachments
     * @param BodyType|null $contentType Null when no content was saved
     * @param int|null $resentFromEntryId The logged mail this one resent, while that one is kept
     */
    public function __construct(
        private readonly int $id,
        private readonly ?int $activityId,
        private readonly ?string $correlationId,
        private readonly string $sender,
        private readonly string $recipients,
        private readonly string $cc,
        private readonly string $bcc,
        private readonly string $subject,
        private readonly int $storeId,
        private readonly EmailStatus $status,
        private readonly ?string $statusMessage,
        private readonly string $sentAt,
        private readonly array $addresses,
        private readonly array $attachments = [],
        private readonly ?BodyType $contentType = null,
        private readonly ?int $resentFromEntryId = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getActivityId(): ?int
    {
        return $this->activityId;
    }

    /**
     * @inheritDoc
     */
    public function getCorrelationId(): ?string
    {
        return $this->correlationId;
    }

    /**
     * @inheritDoc
     */
    public function getSender(): string
    {
        return $this->sender;
    }

    /**
     * @inheritDoc
     */
    public function getRecipients(): string
    {
        return $this->recipients;
    }

    /**
     * @inheritDoc
     */
    public function getCc(): string
    {
        return $this->cc;
    }

    /**
     * @inheritDoc
     */
    public function getBcc(): string
    {
        return $this->bcc;
    }

    /**
     * @inheritDoc
     */
    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * @inheritDoc
     */
    public function hasContent(): bool
    {
        return $this->contentType !== null;
    }

    /**
     * @inheritDoc
     */
    public function getContentType(): ?BodyType
    {
        return $this->contentType;
    }

    /**
     * @inheritDoc
     */
    public function getStoreId(): int
    {
        return $this->storeId;
    }

    /**
     * @inheritDoc
     */
    public function getStatus(): EmailStatus
    {
        return $this->status;
    }

    /**
     * @inheritDoc
     */
    public function getStatusMessage(): ?string
    {
        return $this->statusMessage;
    }

    /**
     * @inheritDoc
     */
    public function getSentAt(): string
    {
        return $this->sentAt;
    }

    /**
     * @inheritDoc
     */
    public function getAddresses(): array
    {
        return $this->addresses;
    }

    /**
     * @inheritDoc
     */
    public function getAttachments(): array
    {
        return $this->attachments;
    }

    /**
     * @inheritDoc
     */
    public function getResentFromEntryId(): ?int
    {
        return $this->resentFromEntryId;
    }
}
