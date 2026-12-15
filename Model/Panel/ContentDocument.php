<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Panel;

use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\Escaper;

/**
 * The document a saved mail is shown as, inside a sandboxed frame
 *
 * HTML is shown as the mail had it: the frame, not this document, keeps its scripts from running. Plain text is
 * escaped and shown preformatted, so it is never read as markup. Bytes that are not UTF-8 are replaced, because the
 * document is printed into an attribute that must be valid UTF-8.
 */
class ContentDocument
{
    /**
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly Escaper $escaper
    ) {
    }

    /**
     * The document of the saved content
     *
     * @param string $content
     * @param BodyType $type
     * @return string
     */
    public function of(string $content, BodyType $type): string
    {
        $content = (string) mb_scrub($content, 'UTF-8');

        return match ($type) {
            BodyType::Html => $content,
            BodyType::Plain => '<pre style="white-space:pre-wrap">'
                . $this->text($this->escaper->escapeHtml($content))
                . '</pre>',
        };
    }

    /**
     * The escaped text, which the escaper gives as a string for the string it is given
     *
     * Some versions of the escaper declare their answer as a string or a list, whichever they were given. Anything but
     * a string here means the escaper no longer escapes text as text, so it is refused rather than printed.
     *
     * @param mixed $escaped
     * @return string
     * @throws \UnexpectedValueException
     */
    private function text(mixed $escaped): string
    {
        if (is_string($escaped)) {
            return $escaped;
        }

        throw new \UnexpectedValueException('The escaper did not give the escaped text as a string.');
    }
}
