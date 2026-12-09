<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Panel;

use Hryvinskyi\EmailLogger\Api\FileSizeFormatterInterface;

/**
 * A file's size as people read it: in the largest unit it reaches, kilobytes and megabytes with one decimal; a size
 * that was not known is said to be unknown
 */
class FileSize implements FileSizeFormatterInterface
{
    private const int KILOBYTE = 1024;
    private const int MEGABYTE = 1048576;

    /**
     * @inheritDoc
     */
    public function format(?int $bytes): string
    {
        return match (true) {
            $bytes === null => (string) __('size unknown'),
            $bytes >= self::MEGABYTE => sprintf('%.1f MB', $bytes / self::MEGABYTE),
            $bytes >= self::KILOBYTE => sprintf('%.1f KB', $bytes / self::KILOBYTE),
            default => $bytes . ' B',
        };
    }
}
