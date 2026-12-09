<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Attachment;

/**
 * The Content-Disposition header that offers a file of a logged mail as a download under its own name
 *
 * The name comes from the mail and is untrusted. The quoted fallback name holds printable ASCII only, without a quote,
 * a backslash (which would escape the closing quote), a slash or a semicolon; every other character becomes "_". The
 * encoded name keeps the spelling, without line breaks, control characters or slashes. A name with nothing left is
 * "attachment".
 */
class DownloadDisposition
{
    private const string FALLBACK_NAME = 'attachment';
    private const string UNSAFE_IN_QUOTES = '/[^\x20-\x7E]|["\\\\\/;]/u';
    private const string UNSAFE_ENCODED = '/[\x00-\x1F\x7F\/\\\\]/u';

    /**
     * The header value for a file of this name
     *
     * @param string $fileName
     * @return string
     */
    public function header(string $fileName): string
    {
        $name = (string) mb_scrub($fileName, 'UTF-8');
        $encodable = (string) preg_replace(self::UNSAFE_ENCODED, '', $name);
        if (trim($encodable) === '') {
            $name = $encodable = self::FALLBACK_NAME;
        }

        return sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            (string) preg_replace(self::UNSAFE_IN_QUOTES, '_', $name),
            rawurlencode($encodable)
        );
    }
}
