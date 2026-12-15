<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Attachment;

use Hryvinskyi\EmailLogger\Model\Attachment\DownloadDisposition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A file of a logged mail is always offered as a download, under a name taken from the mail, which is untrusted: the
 * name can neither end its parameter, nor start another header, nor name a path, and keeps its spelling in the
 * encoded form
 */
class DownloadDispositionTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'a plain name is kept as it is' => [
                'invoice-1001.pdf',
                'attachment; filename="invoice-1001.pdf"; filename*=UTF-8\'\'invoice-1001.pdf',
            ],
            'a quote cannot end the quoted name' => [
                'evil".html',
                'attachment; filename="evil_.html"; filename*=UTF-8\'\'evil%22.html',
            ],
            'a backslash cannot escape the closing quote, and a line break cannot start a header' => [
                "a\\\r\nX-Injected: 1",
                'attachment; filename="a___X-Injected: 1"; filename*=UTF-8\'\'aX-Injected%3A%201',
            ],
            'slashes and a semicolon name no path and end no parameter' => [
                '../etc/passwd;x',
                'attachment; filename=".._etc_passwd_x"; filename*=UTF-8\'\'..etcpasswd%3Bx',
            ],
            'a name outside ASCII keeps its spelling in the encoded name only' => [
                'Рахунок №5.pdf',
                'attachment; filename="_______ _5.pdf"; '
                . 'filename*=UTF-8\'\'%D0%A0%D0%B0%D1%85%D1%83%D0%BD%D0%BE%D0%BA%20%E2%84%965.pdf',
            ],
            'bytes that are no UTF-8 are replaced, not passed on' => [
                "inv\xffoice.pdf",
                'attachment; filename="inv?oice.pdf"; filename*=UTF-8\'\'inv%3Foice.pdf',
            ],
            'a name with nothing usable left is "attachment"' => [
                "\r\n/",
                'attachment; filename="attachment"; filename*=UTF-8\'\'attachment',
            ],
        ];
    }

    /**
     * @dataProvider names
     */
    #[DataProvider('names')]
    public function testTheFileIsOfferedAsADownloadUnderASafeName(string $fileName, string $header): void
    {
        self::assertSame($header, (new DownloadDisposition())->header($fileName));
    }
}
