<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Migration;

use Hryvinskyi\EmailLogger\Model\Migration\MultipartReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A part that says it is base64 but holds text no base64 decoder accepts is kept as it was written, rather than
 * turned into the bytes a lenient decoder would guess
 *
 * A body that opens with a boundary line is multipart even when it was cut off before its closing delimiter: every
 * part that ends at a later delimiter is kept, at any depth, and the part the cut runs through is left out. Text that
 * opens with a line of dashes but whose first part carries no Content-Type header is no multipart body.
 */
class MultipartReaderTest extends TestCase
{
    private const HTML_PART = "Content-Type: text/html; charset=utf-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n"
        . "\r\n"
        . "<p style=3D\"color: red\">Thank you</p>\r\n";

    /**
     * @return array<string, array{string, list<array{type: string, attachment: bool, content: string}>}>
     */
    public static function cutBodies(): array
    {
        $html = [['type' => 'text/html', 'attachment' => false, 'content' => '<p style="color: red">Thank you</p>']];

        return [
            'cut inside a base64 file after the HTML part: the HTML part is kept' => [
                "--Boundary-M\r\n"
                . self::HTML_PART
                . "--Boundary-M\r\n"
                . "Content-Type: application/pdf; name=invoice.pdf\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=invoice.pdf\r\n"
                . "\r\n"
                . "JVBERi0xLjQKJcOkw7zDtsOfCjIgMCBvYmoKPDwvTGVuZ3Ro",
                $html,
            ],
            'cut inside a file of a nested part: the nested HTML part before it is kept' => [
                "--Boundary-M\r\n"
                . "Content-Type: multipart/related; boundary=\"Boundary-R\"\r\n"
                . "\r\n"
                . "--Boundary-R\r\n"
                . self::HTML_PART
                . "--Boundary-R\r\n"
                . "Content-Type: image/png\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: inline; filename=logo.png\r\n"
                . "\r\n"
                . "iVBORw0KGgoAAAANSUhEUgAA",
                $html,
            ],
            'cut inside the HTML part itself: no part is left' => [
                "--Boundary-M\r\n" . substr(self::HTML_PART, 0, -12),
                [],
            ],
            'cut inside the headers of its first part, after its Content-Type: no part is left' => [
                "--Boundary-M\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Enc",
                [],
            ],
        ];
    }

    /**
     * @dataProvider cutBodies
     * @param string $body
     * @param list<array{type: string, attachment: bool, content: string}> $leaves
     */
    #[DataProvider('cutBodies')]
    public function testABodyCutOffBeforeItsClosingDelimiterKeepsOnlyItsCompleteParts(string $body, array $leaves): void
    {
        self::assertSame($leaves, (new MultipartReader())->leaves($body));
    }

    public function testPlainTextThatOpensWithARowOfDashesIsNoMultipartBody(): void
    {
        self::assertNull(
            (new MultipartReader())->leaves("----------\r\nOrder summary\r\n\r\nTotal: 10.00 EUR\r\n")
        );
    }

    public function testAPartThatIsNoValidBase64IsKeptAsItWasWritten(): void
    {
        $leaves = (new MultipartReader())->leaves(
            "--Boundary-A\r\n"
            . "Content-Type: text/plain; charset=utf-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "\r\n"
            . "Thank you, *really*!\r\n"
            . "--Boundary-A--\r\n"
        );

        self::assertSame(
            [['type' => 'text/plain', 'attachment' => false, 'content' => 'Thank you, *really*!']],
            $leaves
        );
    }
}
