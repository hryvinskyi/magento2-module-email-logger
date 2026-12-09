<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;

/**
 * A mail to be logged, as the writer stores it; created through the generated NewEntryFactory with named arguments
 *
 * Content is stored with its type or not at all.
 */
class NewEntry
{
    /**
     * @param string $sender Shown as "Name <address>"
     * @param string $recipients To recipients, shown as "Name <address>, …"; empty when none
     * @param string $cc Cc recipients, shown the same way; empty when none
     * @param string $bcc Bcc recipients, shown the same way; empty when none
     * @param string $subject
     * @param string|null $content The message itself, or null when it is not kept
     * @param int $storeId
     * @param EmailStatus $status
     * @param string|null $statusMessage Why the mail failed or was held back
     * @param string $sentAt In UTC, as "Y-m-d H:i:s"
     * @param list<EmailAddressInterface> $addresses
     * @param list<NewAttachment> $attachments Every file the mail carried, in the order it held them
     * @param BodyType|null $contentType Set exactly when the content is
     * @param int|null $resentFromEntryId The logged mail this one is a resend of, or null when it is no resend
     * @throws \InvalidArgumentException When the content and its type are not both set or both null
     */
    public function __construct(
        public readonly string $sender,
        public readonly string $recipients,
        public readonly string $cc,
        public readonly string $bcc,
        public readonly string $subject,
        public readonly ?string $content,
        public readonly int $storeId,
        public readonly EmailStatus $status,
        public readonly ?string $statusMessage,
        public readonly string $sentAt,
        public readonly array $addresses,
        public readonly array $attachments = [],
        public readonly ?BodyType $contentType = null,
        public readonly ?int $resentFromEntryId = null
    ) {
        if (($content === null) !== ($contentType === null)) {
            throw new \InvalidArgumentException('A mail\'s content is stored with its content type or not at all.');
        }
    }
}
