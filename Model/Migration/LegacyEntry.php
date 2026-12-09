<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;

/**
 * A logged mail that still waits for its activity, as the backfill reads it; created through the generated
 * LegacyEntryFactory with named arguments
 */
class LegacyEntry
{
    /**
     * @param int $id
     * @param string $sender The From line, as "Name <address>"
     * @param string $recipients The To line, as "Name <address>, …"; empty when none
     * @param string $cc The Cc line, the same way
     * @param string $bcc The Bcc line, the same way
     * @param string $subject
     * @param string|null $content The stored message, or null when none was kept
     * @param bool $contentDecoded Whether the content is stored with its type, as this version stores it
     * @param int|null $storeId
     * @param EmailStatus $status
     * @param string|null $statusMessage Why the mail failed or was held back
     * @param string $sentAt As the database gave it, meant as "Y-m-d H:i:s" in UTC
     * @param bool $hasAddresses Whether its addresses are stored one by one already
     */
    public function __construct(
        public readonly int $id,
        public readonly string $sender,
        public readonly string $recipients,
        public readonly string $cc,
        public readonly string $bcc,
        public readonly string $subject,
        public readonly ?string $content,
        public readonly bool $contentDecoded,
        public readonly ?int $storeId,
        public readonly EmailStatus $status,
        public readonly ?string $statusMessage,
        public readonly string $sentAt,
        public readonly bool $hasAddresses
    ) {
    }
}
