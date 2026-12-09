<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;

/**
 * One file a logged mail carried, as it is read back
 *
 * The file's bytes are not part of it: they can be megabytes long, hold personal data, and most readers only list the
 * file. They are read on their own through EmailLogEntryRepositoryInterface::getAttachmentContent(), by a reader that
 * may see them. A file is listed whether or not its bytes were saved.
 *
 * @api
 */
interface EmailAttachmentInterface
{
    /**
     * The stored file's id
     *
     * @return int
     */
    public function getId(): int;

    /**
     * The name the file was sent under
     *
     * @return string
     */
    public function getFileName(): string;

    /**
     * The media type of the file, such as "application/pdf"
     *
     * @return string
     */
    public function getContentType(): string;

    /**
     * Whether the file was attached on its own or shown inside the body
     *
     * @return AttachmentDisposition
     */
    public function getDisposition(): AttachmentDisposition;

    /**
     * The id the body referred to the file by, or null when the mail gave it none
     *
     * @return string|null
     */
    public function getContentId(): ?string;

    /**
     * The size of the file as it was sent, in bytes, whether or not its bytes were saved
     *
     * @return int|null Null when it was not known: the mail held the file as a stream that could be read only once,
     *     by the transport that sent it, so neither its size nor its bytes were read
     */
    public function getSize(): ?int;

    /**
     * Whether the file's bytes were saved
     *
     * A file larger than the size limit, or sent while saving was off, is only listed.
     *
     * @return bool
     */
    public function isSaved(): bool;
}
