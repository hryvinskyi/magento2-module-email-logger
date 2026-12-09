<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model;

use Hryvinskyi\EmailLogger\Api\ConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads the email log's settings from the store configuration
 */
class Config implements ConfigInterface
{
    public const string XML_PATH_ENABLED = 'email_logger/general/enabled';
    public const string XML_PATH_LOG_FAILURES = 'email_logger/general/log_failures';
    public const string XML_PATH_SAVE_CONTENT = 'email_logger/general/save_content';
    public const string XML_PATH_SAVE_ATTACHMENTS = 'email_logger/general/save_attachments';
    public const string XML_PATH_ATTACHMENT_MAX_SIZE = 'email_logger/general/attachment_max_size';
    public const string XML_PATH_SENT_DAYS = 'email_logger/retention/sent_days';
    public const string XML_PATH_FAILED_DAYS = 'email_logger/retention/failed_days';

    /**
     * The most one stored file can hold: the largest MEDIUMBLOB, one byte less than 16 MB
     */
    private const int LARGEST_STORED_FILE = 16777215;

    /**
     * The largest file to save, in megabytes, when the setting holds no usable size
     */
    private const int DEFAULT_ATTACHMENT_MAX_MEGABYTES = 10;

    private const int BYTES_PER_MEGABYTE = 1048576;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * @inheritDoc
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function logsFailures(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_LOG_FAILURES, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function savesContent(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SAVE_CONTENT, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function savesAttachments(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SAVE_ATTACHMENTS, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function getAttachmentMaxBytes(?int $storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_ATTACHMENT_MAX_SIZE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        $megabytes = is_numeric($value) && (int) $value >= 0
            ? (int) $value
            : self::DEFAULT_ATTACHMENT_MAX_MEGABYTES;
        if ($megabytes > intdiv(self::LARGEST_STORED_FILE, self::BYTES_PER_MEGABYTE)) {
            return self::LARGEST_STORED_FILE;
        }

        return $megabytes * self::BYTES_PER_MEGABYTE;
    }

    /**
     * @inheritDoc
     */
    public function getSentRetentionDays(?int $storeId = null): int
    {
        return $this->days(self::XML_PATH_SENT_DAYS, $storeId);
    }

    /**
     * @inheritDoc
     */
    public function getFailedRetentionDays(?int $storeId = null): int
    {
        return $this->days(self::XML_PATH_FAILED_DAYS, $storeId);
    }

    /**
     * A number of days from the configuration; anything that is no positive number keeps everything
     *
     * @param string $path
     * @param int|null $storeId
     * @return int
     */
    private function days(string $path, ?int $storeId): int
    {
        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return is_numeric($value) ? max(0, (int) $value) : 0;
    }
}
