<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Migration;

use Hryvinskyi\EmailLogger\Model\Migration\LegacyContent;
use Hryvinskyi\EmailLogger\Model\Migration\MultipartReader;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterfaceFactory;
use Hryvinskyi\EmailTransport\Model\Data\MailBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Content stored quoted-printable, with no content type, is kept decoded, and is HTML exactly when the decoded text
 * holds one of the tags an HTML mail is built from, in any letter case
 *
 * Content stored as a whole multipart body is reduced to its first HTML part, else its first plain-text part, decoded
 * by the part's own transfer encoding and typed by the part's own media type; a file attached to the mail is no text
 * part, and a body without a text part is not kept. A body cut off before its closing delimiter, as the old column
 * cut long mails, is still multipart: its text part is kept only when the cut leaves it whole, and the raw body is
 * never kept as the text.
 */
class LegacyContentTest extends TestCase
{
    private const HTML = '<p style="color: red">Thank you for your order</p>';
    private const HTML_QUOTED_PRINTABLE = "<p style=3D\"color: red\">Thank you=\r\n for your order</p>";
    private const PDF = "--Boundary-PDF\r\n"
        . "Content-Type: application/pdf; name=invoice.pdf\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "Content-Disposition: attachment; name=invoice.pdf;\r\n filename=invoice.pdf\r\n"
        . "\r\n"
        . "JVBERi0xLjQKJcOkw7zDtsOfCjIgMCBvYmoKPDwvTGVuZ3RoIDMgMCBSPj4Kc3RyZWFtCg==\r\n";

    /**
     * @return array<string, array{string, string, BodyType}>
     */
    public static function contents(): array
    {
        return [
            'the stored text is decoded' => [
                "<p style=3D\"color: red\">Thank you=\r\n for your order</p>",
                '<p style="color: red">Thank you for your order</p>',
                BodyType::Html,
            ],
            'an html tag makes it html' => ['<html>Hi</html>', '<html>Hi</html>', BodyType::Html],
            'a body tag makes it html' => ['<body class=3D"x">Hi', '<body class="x">Hi', BodyType::Html],
            'a div tag makes it html' => ['<div>Hi</div>', '<div>Hi</div>', BodyType::Html],
            'a table tag makes it html' => ['<table><tr><td>Hi', '<table><tr><td>Hi', BodyType::Html],
            'a line break tag makes it html' => ['Hi<br/>there', 'Hi<br/>there', BodyType::Html],
            'a tag in capitals makes it html' => ['<DIV>Hi</DIV>', '<DIV>Hi</DIV>', BodyType::Html],
            'text without a tag is plain' => [
                'Thank you for your order',
                'Thank you for your order',
                BodyType::Plain,
            ],
            'an address in angle brackets is no tag' => [
                'Write to <peter@example.com> or <brian@example.com>',
                'Write to <peter@example.com> or <brian@example.com>',
                BodyType::Plain,
            ],
        ];
    }

    /**
     * @return array<string, array{string, array{string, BodyType}|null}>
     */
    public static function multipartBodies(): array
    {
        return [
            'alternative: the HTML part after the plain one, decoded from quoted-printable' => [
                "--Boundary-A\r\n"
                . "Content-Type: text/plain; charset=utf-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n"
                . "\r\n"
                . "Thank you for your order\r\n"
                . "--Boundary-A\r\n"
                . "Content-Type: text/html; charset=utf-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n"
                . "\r\n"
                . self::HTML_QUOTED_PRINTABLE . "\r\n"
                . "--Boundary-A--\r\n",
                [self::HTML, BodyType::Html],
            ],
            'mixed: the HTML part decoded from base64, the attached PDF left out' => [
                "--Boundary-M\r\n"
                . "Content-Type: text/html; charset=utf-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . "\r\n"
                . chunk_split(base64_encode(self::HTML), 20, "\r\n")
                . "\r\n"
                . str_replace('Boundary-PDF', 'Boundary-M', self::PDF)
                . "--Boundary-M--\r\n",
                [self::HTML, BodyType::Html],
            ],
            'a text part inside a nested multipart, named by a quoted boundary' => [
                "--Boundary-M\r\n"
                . "Content-Type: multipart/alternative;\r\n boundary=\"Boundary-A\"\r\n"
                . "\r\n"
                . "--Boundary-A\r\n"
                . "Content-Type: text/html; charset=utf-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n"
                . "\r\n"
                . self::HTML_QUOTED_PRINTABLE . "\r\n"
                . "--Boundary-A--\r\n"
                . "\r\n"
                . str_replace('Boundary-PDF', 'Boundary-M', self::PDF)
                . "--Boundary-M--\r\n",
                [self::HTML, BodyType::Html],
            ],
            'only a plain-text part: plain text, though it shows a tag' => [
                "--Boundary-A\r\n"
                . "Content-Type: text/plain; charset=utf-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n"
                . "\r\n"
                . "Wrap each paragraph in <p> and </p>.\r\n"
                . "--Boundary-A--\r\n",
                ['Wrap each paragraph in <p> and </p>.', BodyType::Plain],
            ],
            'an HTML file attached to a plain-text mail is no text part' => [
                "--Boundary-M\r\n"
                . "Content-Type: text/plain; charset=utf-8\r\n"
                . "\r\n"
                . "See the attached page.\r\n"
                . "--Boundary-M\r\n"
                . "Content-Type: text/html; charset=utf-8; name=page.html\r\n"
                . "Content-Disposition: attachment; filename=page.html\r\n"
                . "\r\n"
                . self::HTML . "\r\n"
                . "--Boundary-M--\r\n",
                ['See the attached page.', BodyType::Plain],
            ],
            'cut off inside its HTML part: not kept' => [
                "--Boundary-M\r\n"
                . "Content-Type: text/html; charset=utf-8\r\n"
                . "Content-Transfer-Encoding: quoted-printable\r\n"
                . "\r\n"
                . "<p style=3D\"color: red\">Thank you=\r\n for yo",
                null,
            ],
            'no text part: not kept' => [
                str_replace('Boundary-PDF', 'Boundary-M', self::PDF) . "--Boundary-M--\r\n",
                null,
            ],
        ];
    }

    /**
     * @dataProvider contents
     * @param string $stored
     * @param string $text
     * @param BodyType $type
     */
    #[DataProvider('contents')]
    public function testStoredContentIsDecodedAndTyped(string $stored, string $text, BodyType $type): void
    {
        $content = $this->legacyContent()->decode($stored);

        self::assertSame([$text, $type], [$content?->getContent(), $content?->getType()]);
    }

    /**
     * @dataProvider multipartBodies
     * @param string $stored
     * @param array{string, BodyType}|null $expected The text kept and its type, or null when nothing is kept
     */
    #[DataProvider('multipartBodies')]
    public function testAMultipartBodyIsReducedToItsTextPart(string $stored, ?array $expected): void
    {
        $content = $this->legacyContent()->decode($stored);

        self::assertSame($expected, $content === null ? null : [$content->getContent(), $content->getType()]);
    }

    /**
     * @return LegacyContent
     */
    private function legacyContent(): LegacyContent
    {
        $factory = $this->createMock(MailBodyInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(
            static fn (array $data): MailBodyInterface
                => (new \ReflectionClass(MailBody::class))->newInstanceArgs($data)
        );

        return new LegacyContent($factory, new MultipartReader());
    }
}
