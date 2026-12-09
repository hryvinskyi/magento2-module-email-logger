<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterfaceFactory;

/**
 * Turns content stored as it went over the wire, without a content type, into the text of the mail with its kind
 *
 * A mail that carried files, or both an HTML and a plain-text version, was stored as its whole multipart body. Such
 * content is reduced to its first HTML part, or to its first plain-text part when it has no HTML one, decoded by that
 * part's own transfer encoding and typed by that part's own media type. A file attached to the mail is never taken
 * for its text, whatever its type, and the files themselves are not kept: nothing recorded their names or sizes.
 * Content with no text part is not kept at all. A multipart body the old column cut off is still read as one: its text
 * part counts only when it ends before the cut, so the body is never kept as raw MIME, and a text part the cut runs
 * through is not kept either.
 *
 * Any other content is quoted-printable. Nothing recorded which kind of text it was, so the decoded text is taken for
 * HTML when it holds a tag an HTML mail is built from (html, body, p, div, table or br, in any letter case) and for
 * plain text otherwise. A tag is its name followed by anything but a letter or digit, so an address in angle brackets
 * such as "<peter@example.com>" is no "<p" tag.
 */
class LegacyContent
{
    private const string HTML_TAG = '/<(?:html|body|p|div|table|br)\b/i';

    /**
     * The media types of a text part, in the order they are preferred, with the kind of text each one is
     */
    private const array TEXT_TYPES = [
        'text/html' => BodyType::Html,
        'text/plain' => BodyType::Plain,
    ];

    /**
     * @param MailBodyInterfaceFactory $bodyFactory
     * @param MultipartReader $multipartReader
     */
    public function __construct(
        private readonly MailBodyInterfaceFactory $bodyFactory,
        private readonly MultipartReader $multipartReader
    ) {
    }

    /**
     * The decoded text with its kind, or null when the stored content holds no text
     *
     * @param string $stored
     * @return MailBodyInterface|null
     */
    public function decode(string $stored): ?MailBodyInterface
    {
        $parts = $this->multipartReader->leaves($stored);
        if ($parts === null) {
            $text = quoted_printable_decode($stored);

            return $this->body($text, preg_match(self::HTML_TAG, $text) === 1 ? BodyType::Html : BodyType::Plain);
        }

        foreach (self::TEXT_TYPES as $mediaType => $kind) {
            foreach ($parts as $part) {
                if ($part['type'] === $mediaType && !$part['attachment']) {
                    return $this->body($part['content'], $kind);
                }
            }
        }

        return null;
    }

    /**
     * A text of the given kind
     *
     * @param string $content
     * @param BodyType $type
     * @return MailBodyInterface
     */
    private function body(string $content, BodyType $type): MailBodyInterface
    {
        return $this->bodyFactory->create(['content' => $content, 'type' => $type]);
    }
}
