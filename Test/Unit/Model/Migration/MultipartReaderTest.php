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
 * A body is multipart from its first delimiter line on, whatever text a mail library wrote before it, and stays so
 * when it was cut off before its closing delimiter: every part that ends at a later delimiter is kept, at any depth,
 * and the part the cut runs through is left out. Text with a line of dashes, at its start or after some prose, whose
 * first part carries no Content-Type header is no multipart body.
 */
class MultipartReaderTest extends TestCase
{
    private const HTML_PART = "Content-Type: text/html; charset=utf-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n"
        . "\r\n"
        . "<p style=3D\"color: red\">Thank you</p>\r\n";

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
        . "trailer << /Root 1 0 R >>\n%%EOF\n";

    /**
     * A body with an HTML part and an attached PDF, byte for byte as a mail library of Magento 2.4.7 and earlier wrote
     * one: a line of text before the first delimiter line, CRLF line breaks, no line break after the closing delimiter
     */
    private const PREAMBLE_BODY = "This is a message in Mime Format.  If you see this, "
        . "your mail reader does not support this format.\r\n"
        . "\r\n"
        . "--=_f2b489fb96c82640427b29107f8ef1cd\r\n"
        . "Content-Type: text/html; charset=utf-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n"
        . "\r\n"
        . "<p style=3D\"color: red\">Thank you</p>\r\n"
        . "--=_f2b489fb96c82640427b29107f8ef1cd\r\n"
        . "Content-Type: application/pdf\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "Content-Disposition: attachment; filename=\"invoice.pdf\"\r\n"
        . "\r\n"
        . "JVBERi0xLjQKMSAwIG9iaiA8PCAvVHlwZSAvQ2F0YWxvZyAvUGFnZXMgMiAwIFIgPj4gZW5k\r\n"
        . "b2JqCnRyYWlsZXIgPDwgL1Jvb3QgMSAwIFIgPj4KJSVFT0YK\r\n"
        . "--=_f2b489fb96c82640427b29107f8ef1cd--";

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

    public function testTextBeforeTheFirstDelimiterLineDoesNotStopABodyFromBeingReadAsMultipart(): void
    {
        self::assertSame(
            [
                ['type' => 'text/html', 'attachment' => false, 'content' => '<p style="color: red">Thank you</p>'],
                ['type' => 'application/pdf', 'attachment' => true, 'content' => self::PDF],
            ],
            (new MultipartReader())->leaves(self::PREAMBLE_BODY)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plainTextsWithARowOfDashes(): array
    {
        return [
            'the row of dashes opens the text' => ["----------\r\nOrder summary\r\n\r\nTotal: 10.00 EUR\r\n"],
            'the row of dashes comes after some prose' => [
                "Thank you for your order.\r\n----------\r\nOrder summary\r\n\r\nTotal: 10.00 EUR\r\n",
            ],
        ];
    }

    /**
     * @dataProvider plainTextsWithARowOfDashes
     * @param string $text
     */
    #[DataProvider('plainTextsWithARowOfDashes')]
    public function testPlainTextWithARowOfDashesIsNoMultipartBody(string $text): void
    {
        self::assertNull((new MultipartReader())->leaves($text));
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
