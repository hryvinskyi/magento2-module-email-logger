<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Panel;

use Hryvinskyi\EmailLogger\Model\Panel\FileSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A file's size as people read it: bytes below a kilobyte, kilobytes below a megabyte, megabytes above, and a size
 * nobody knew said to be unknown
 */
class FileSizeTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function sizes(): array
    {
        return [
            'the largest size in bytes' => [1023, '1023 B'],
            'one kilobyte' => [1024, '1.0 KB'],
            'the largest size in kilobytes' => [1048575, '1024.0 KB'],
            'one megabyte' => [1048576, '1.0 MB'],
        ];
    }

    /**
     * @dataProvider sizes
     */
    #[DataProvider('sizes')]
    public function testTheSizeIsShownInTheLargestUnitItReaches(int $bytes, string $shown): void
    {
        self::assertSame($shown, (new FileSize())->format($bytes));
    }

    public function testASizeNobodyKnewIsSaidToBeUnknown(): void
    {
        self::assertSame('size unknown', (new FileSize())->format(null));
    }
}
