<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

/**
 * The size of a file a logged mail carried, as people read it, wherever it is shown
 *
 * @api
 */
interface FileSizeFormatterInterface
{
    /**
     * The size with its unit, in the largest unit it reaches, or words saying it is unknown
     *
     * @param int|null $bytes Null when the size was not known
     * @return string Such as "512 B", "84.0 KB", "1.5 MB" or "size unknown"
     */
    public function format(?int $bytes): string;
}
