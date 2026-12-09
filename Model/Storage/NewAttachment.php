<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;

/**
 * A file of a mail to be logged, as the writer stores it; created through the generated NewAttachmentFactory with
 * named arguments
 *
 * The file is always listed with its name, type and size; its bytes are stored only when they are given.
 */
class NewAttachment
{
    /**
     * @param string $fileName
     * @param string $contentType
     * @param AttachmentDisposition $disposition
     * @param int|null $size The size of the file as it was sent, in bytes; null when it was not known
     * @param string|null $content The bytes to keep, or null when the file is only listed
     * @param string|null $contentId
     */
    public function __construct(
        public readonly string $fileName,
        public readonly string $contentType,
        public readonly AttachmentDisposition $disposition,
        public readonly ?int $size,
        public readonly ?string $content,
        public readonly ?string $contentId = null
    ) {
    }
}
