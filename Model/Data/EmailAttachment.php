<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Data;

use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;

/**
 * A file of a logged mail as it is read back; created through the generated EmailAttachmentInterfaceFactory with the
 * arguments "id", "fileName", "contentType", "disposition", "size", "saved" and "contentId"
 */
class EmailAttachment implements EmailAttachmentInterface
{
    /**
     * @param int $id
     * @param string $fileName
     * @param string $contentType
     * @param AttachmentDisposition $disposition
     * @param int|null $size Null when the size was not known
     * @param bool $saved
     * @param string|null $contentId
     */
    public function __construct(
        private readonly int $id,
        private readonly string $fileName,
        private readonly string $contentType,
        private readonly AttachmentDisposition $disposition,
        private readonly ?int $size,
        private readonly bool $saved,
        private readonly ?string $contentId = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getFileName(): string
    {
        return $this->fileName;
    }

    /**
     * @inheritDoc
     */
    public function getContentType(): string
    {
        return $this->contentType;
    }

    /**
     * @inheritDoc
     */
    public function getDisposition(): AttachmentDisposition
    {
        return $this->disposition;
    }

    /**
     * @inheritDoc
     */
    public function getContentId(): ?string
    {
        return $this->contentId;
    }

    /**
     * @inheritDoc
     */
    public function getSize(): ?int
    {
        return $this->size;
    }

    /**
     * @inheritDoc
     */
    public function isSaved(): bool
    {
        return $this->saved;
    }
}
