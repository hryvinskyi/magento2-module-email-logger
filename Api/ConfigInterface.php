<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

/**
 * Settings of the email log, per store view
 *
 * A null store id reads the current store view.
 *
 * @api
 */
interface ConfigInterface
{
    /**
     * Whether mails sent from the store view are logged
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool;

    /**
     * Whether mails the transport refused are logged too
     *
     * @param int|null $storeId
     * @return bool
     */
    public function logsFailures(?int $storeId = null): bool;

    /**
     * Whether a logged mail keeps its content
     *
     * @param int|null $storeId
     * @return bool
     */
    public function savesContent(?int $storeId = null): bool;

    /**
     * Whether a logged mail keeps the bytes of its files; they are kept only while its content is kept too
     *
     * @param int|null $storeId
     * @return bool
     */
    public function savesAttachments(?int $storeId = null): bool;

    /**
     * The largest file whose bytes are kept, in bytes; larger files are only listed
     *
     * The setting is in megabytes. A stored value that is no number, or a negative one, reads as 10 MB.
     *
     * @param int|null $storeId
     * @return int Never negative and never more than 16 777 215, the most one stored file can hold
     */
    public function getAttachmentMaxBytes(?int $storeId = null): int;

    /**
     * How many days mails that were sent or held back are kept; 0 keeps them
     *
     * @param int|null $storeId
     * @return int Never negative
     */
    public function getSentRetentionDays(?int $storeId = null): int;

    /**
     * How many days mails that failed are kept; 0 keeps them
     *
     * @param int|null $storeId
     * @return int Never negative
     */
    public function getFailedRetentionDays(?int $storeId = null): int;
}
