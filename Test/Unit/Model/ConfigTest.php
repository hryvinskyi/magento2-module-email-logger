<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model;

use Hryvinskyi\EmailLogger\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Retention is read per store view and per outcome, and a stored value that is no number of days keeps everything;
 * the largest attachment to save is read in bytes, never larger than its column holds
 */
class ConfigTest extends TestCase
{
    /**
     * @return array<string, array{string|null, string|null, int, int}>
     */
    public static function storedDays(): array
    {
        return [
            'days are read per outcome' => ['30', '90', 30, 90],
            'a negative number keeps everything' => ['-1', '-30', 0, 0],
            'a value that is no number keeps everything' => ['thirty', null, 0, 0],
        ];
    }

    /**
     * @dataProvider storedDays
     */
    #[DataProvider('storedDays')]
    public function testRetentionDaysOfAStoreView(?string $sent, ?string $failed, int $sentDays, int $failedDays): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [Config::XML_PATH_SENT_DAYS, ScopeInterface::SCOPE_STORE, 3, $sent],
            [Config::XML_PATH_FAILED_DAYS, ScopeInterface::SCOPE_STORE, 3, $failed],
        ]);
        $config = new Config($scopeConfig);

        self::assertSame($sentDays, $config->getSentRetentionDays(3));
        self::assertSame($failedDays, $config->getFailedRetentionDays(3));
    }

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function storedMaxSizes(): array
    {
        return [
            'megabytes are read as bytes' => ['3', 3145728],
            'sixteen megabytes is one byte more than the column holds, so its largest size is used' => ['16', 16777215],
            'a size past the setting\'s range is cut to the largest size, not refused' => ['40', 16777215],
            'a value that is no number reads as ten megabytes' => ['ten', 10485760],
            'a negative number reads as ten megabytes' => ['-2', 10485760],
        ];
    }

    /**
     * @dataProvider storedMaxSizes
     */
    #[DataProvider('storedMaxSizes')]
    public function testTheLargestAttachmentToSaveOfAStoreView(?string $stored, int $bytes): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [Config::XML_PATH_ATTACHMENT_MAX_SIZE, ScopeInterface::SCOPE_STORE, 3, $stored],
        ]);

        self::assertSame($bytes, (new Config($scopeConfig))->getAttachmentMaxBytes(3));
    }
}
