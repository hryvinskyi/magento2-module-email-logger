<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Panel;

use Hryvinskyi\EmailLogger\Model\Panel\ContentDocument;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The document a saved mail is shown as inside its frame: HTML as the mail had it, plain text as text, never as
 * markup, and always valid UTF-8, which the frame's attribute needs
 */
class ContentDocumentTest extends TestCase
{
    /**
     * @return array<string, array{string, BodyType, string}>
     */
    public static function contents(): array
    {
        return [
            'HTML is shown as the mail had it' => [
                '<p onclick="x()">Hi &amp; bye</p>',
                BodyType::Html,
                '<p onclick="x()">Hi &amp; bye</p>',
            ],
            'plain text is shown as text, its line breaks kept' => [
                "Dear <Jane> & co,\n  \"thanks\"",
                BodyType::Plain,
                '<pre style="white-space:pre-wrap">Dear &lt;Jane&gt; &amp; co,' . "\n" . '  &quot;thanks&quot;</pre>',
            ],
            'bytes that are no UTF-8 are replaced' => [
                "<p>Caf\xe9</p>",
                BodyType::Html,
                '<p>Caf?</p>',
            ],
        ];
    }

    /**
     * @dataProvider contents
     */
    #[DataProvider('contents')]
    public function testTheContentIsShownAsItsTypeAsks(string $content, BodyType $type, string $document): void
    {
        self::assertSame($document, (new ContentDocument(new Escaper()))->of($content, $type));
    }
}
