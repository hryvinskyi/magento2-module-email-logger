<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Reads logged mails
 *
 * @api
 */
interface EmailLogEntryRepositoryInterface
{
    /**
     * One logged mail
     *
     * @param int $entryId
     * @return EmailLogEntryInterface
     * @throws NoSuchEntityException When no logged mail has that id
     */
    public function get(int $entryId): EmailLogEntryInterface;

    /**
     * The logged mail an activity of the journal stands for, or null when there is none
     *
     * @param int $activityId
     * @return EmailLogEntryInterface|null
     */
    public function getByActivityId(int $activityId): ?EmailLogEntryInterface;

    /**
     * The saved content of a logged mail, or null when none was saved or the mail is no longer logged
     *
     * The only read of a mail's content; whoever calls it decides whether the reader may see it.
     *
     * @param int $entryId
     * @return string|null
     */
    public function getContent(int $entryId): ?string;

    /**
     * One file a logged mail carried, without its bytes
     *
     * @param int $attachmentId
     * @return EmailAttachmentInterface
     * @throws NoSuchEntityException When no stored file has that id
     */
    public function getAttachment(int $attachmentId): EmailAttachmentInterface;

    /**
     * The saved bytes of a file, exactly as they were sent
     *
     * Null when they were not saved or the file is no longer logged. The only read of a file's bytes; whoever calls it
     * decides whether the reader may see them.
     *
     * @param int $attachmentId
     * @return string|null
     */
    public function getAttachmentContent(int $attachmentId): ?string;
}
