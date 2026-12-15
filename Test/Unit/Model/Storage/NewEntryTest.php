<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Storage\NewEntry;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A mail's content is stored with its type or not at all, so a reader always knows how to show it
 */
class NewEntryTest extends TestCase
{
    /**
     * @return array<string, array{string|null, BodyType|null}>
     */
    public static function halves(): array
    {
        return [
            'content without its type' => ['<p>Hello</p>', null],
            'a type without content' => [null, BodyType::Html],
        ];
    }

    /**
     * @dataProvider halves
     */
    #[DataProvider('halves')]
    public function testContentAndItsTypeComeTogether(?string $content, ?BodyType $contentType): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NewEntry(
            sender: 'store@example.com',
            recipients: 'jane@example.com',
            cc: '',
            bcc: '',
            subject: 'Hello',
            content: $content,
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: '2026-01-01 10:00:00',
            addresses: [],
            contentType: $contentType
        );
    }
}
