<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

/**
 * Reads the body of a multipart mail, stored as text without the header that named its boundary, into its parts
 *
 * Such a body runs from its first delimiter line, "--" and the boundary, to the closing one, the same line followed by
 * "--"; text with no delimiter line is no multipart body. Text before the first delimiter line, a preamble such as the
 * note some mail libraries write for readers that do not understand MIME, is allowed and left out. A delimiter line
 * alone does not make a multipart body: a boundary may be made of dashes, so a plain-text mail with a row of dashes in
 * it would pass for a multipart body cut off before any whole part, and its text would be lost. The first part after
 * the first delimiter line must also begin as a MIME part does: a header block, ended by an empty line or by the end
 * of the text, that carries a Content-Type header, as every MIME part a mail library writes does. Between the
 * delimiters each part has its headers, an empty line and its body; the line break before a delimiter belongs to the
 * delimiter.
 * A body cut off before its closing delimiter, as a column too short for it cut it, is read all the same: each part
 * that ends at a later delimiter is whole and kept, and the part the cut runs through is left out, unless it is itself
 * multipart, whose own whole parts are kept the same way. Headers continued on an
 * indented line are joined, and their names are read in any letter case. A part whose type is multipart and that
 * names a boundary, quoted or not, is read into its own parts in its place, so the parts come in the order they were
 * written, depth first. Each other part is decoded by its own transfer encoding, quoted-printable or base64; any
 * other encoding, and a base64 body no strict decoder accepts, leaves the body as it was.
 */
class MultipartReader
{
    private const FIRST_DELIMITER = '/^--([0-9A-Za-z\'()+_,\-.\/:=?]{1,70})[ \t]*\r?\n/m';
    private const BOUNDARY_PARAMETER = '/;\s*boundary\s*=\s*(?:"([^"]+)"|([^\s;]+))/i';
    private const HEADER_CONTINUATION = '/\r?\n[ \t]+/';
    private const HEADER_END = '/\r?\n\r?\n/';
    private const LINE_BREAK = '/\r?\n/';
    private const BASE64_LINE_SPACE = " \t\r\n";

    /**
     * The parts that hold no other parts, in the order they were written, or null for text that is no multipart body
     *
     * @param string $text
     * @return list<array{type: string, attachment: bool, content: string}>|null
     */
    public function leaves(string $text): ?array
    {
        if (preg_match(self::FIRST_DELIMITER, $text, $match, PREG_OFFSET_CAPTURE) !== 1
            || !$this->beginsAsPart(substr($text, $match[0][1] + strlen($match[0][0])))
        ) {
            return null;
        }

        return $this->partsWithin($text, $match[1][0]);
    }

    /**
     * Whether text opens with a part's header block, up to an empty line or to its end, naming the part's content type
     *
     * @param string $text The text after the first delimiter line
     * @return bool
     */
    private function beginsAsPart(string $text): bool
    {
        return isset($this->split($text)[0]['content-type']);
    }

    /**
     * The leaf parts of a body divided by the boundary, up to its closing delimiter or to where the body was cut off
     *
     * @param string $body
     * @param string $boundary
     * @return list<array{type: string, attachment: bool, content: string}>
     */
    private function partsWithin(string $body, string $boundary): array
    {
        $delimiter = preg_quote($boundary, '/');
        $closing = '/(?:\A|\r?\n)--' . $delimiter . '--[ \t]*(?:\r?\n|\z)/';
        $closed = preg_match($closing, $body, $match, PREG_OFFSET_CAPTURE) === 1;
        $sections = preg_split(
            '/(?:\A|\r?\n)--' . $delimiter . '[ \t]*(?:\r?\n|\z)/',
            $closed ? substr($body, 0, $match[0][1]) : $body
        );
        $sections = array_slice($sections === false ? [] : $sections, 1);
        $cut = $closed ? null : array_pop($sections);

        $leaves = [];
        foreach ($sections as $section) {
            $leaves = [...$leaves, ...$this->leavesOf($section)];
        }

        return $cut === null ? $leaves : [...$leaves, ...$this->wholeLeavesOfCut($cut)];
    }

    /**
     * The leaf parts one part holds: itself, or the parts of the multipart body it carries
     *
     * @param string $section The part's headers, an empty line and its body
     * @return list<array{type: string, attachment: bool, content: string}>
     */
    private function leavesOf(string $section): array
    {
        [$headers, $body] = $this->split($section);
        $nested = $this->nestedBoundary($headers);
        if ($nested !== null) {
            return $this->partsWithin($body, $nested);
        }

        return [[
            'type' => $this->mediaType($headers),
            'attachment' => str_starts_with(strtolower(trim($headers['content-disposition'] ?? '')), 'attachment'),
            'content' => $this->decoded($body, strtolower(trim($headers['content-transfer-encoding'] ?? ''))),
        ]];
    }

    /**
     * The whole leaf parts of the part a cut runs through: none of a single part, the whole ones of a multipart one
     *
     * @param string $section The part as far as it was kept
     * @return list<array{type: string, attachment: bool, content: string}>
     */
    private function wholeLeavesOfCut(string $section): array
    {
        [$headers, $body] = $this->split($section);
        $nested = $this->nestedBoundary($headers);

        return $nested === null ? [] : $this->partsWithin($body, $nested);
    }

    /**
     * A part's headers and its body
     *
     * @param string $section
     * @return array{array<string, string>, string}
     */
    private function split(string $section): array
    {
        $split = preg_split(self::HEADER_END, $section, 2);

        return [$this->headers($split === false ? $section : $split[0]), $split[1] ?? ''];
    }

    /**
     * The boundary a multipart part names for its own parts, or null for a part that holds no other parts
     *
     * @param array<string,string> $headers
     * @return string|null
     */
    private function nestedBoundary(array $headers): ?string
    {
        $contentType = $headers['content-type'] ?? '';
        if (!str_starts_with($this->mediaType($headers), 'multipart/')
            || preg_match(self::BOUNDARY_PARAMETER, $contentType, $boundary) !== 1
        ) {
            return null;
        }

        return $boundary[2] ?? $boundary[1];
    }

    /**
     * A part's media type in lower case, without its parameters
     *
     * @param array<string,string> $headers
     * @return string
     */
    private function mediaType(array $headers): string
    {
        return strtolower(trim(explode(';', $headers['content-type'] ?? '')[0]));
    }

    /**
     * A part's headers by lower-case name; of a header given twice, the first
     *
     * @param string $block
     * @return array<string, string>
     */
    private function headers(string $block): array
    {
        $headers = [];
        $lines = preg_split(self::LINE_BREAK, (string) preg_replace(self::HEADER_CONTINUATION, ' ', $block));
        foreach ($lines === false ? [] : $lines as $line) {
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $headers[strtolower(trim(substr($line, 0, $colon)))] ??= trim(substr($line, $colon + 1));
        }

        return $headers;
    }

    /**
     * A part's body decoded by its transfer encoding
     *
     * @param string $body
     * @param string $encoding
     * @return string
     */
    private function decoded(string $body, string $encoding): string
    {
        return match ($encoding) {
            'quoted-printable' => quoted_printable_decode($body),
            'base64' => $this->base64Decoded($body),
            default => $body,
        };
    }

    /**
     * A base64 body decoded, its line breaks and spaces ignored; the body as it was when it is no valid base64
     *
     * @param string $body
     * @return string
     */
    private function base64Decoded(string $body): string
    {
        try {
            return sodium_base642bin($body, SODIUM_BASE64_VARIANT_ORIGINAL, self::BASE64_LINE_SPACE);
        } catch (\SodiumException) {
            return $body;
        }
    }
}
