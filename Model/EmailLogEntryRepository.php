<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model;

use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Storage\AttachmentLoader;
use Hryvinskyi\EmailLogger\Model\Storage\EntryLoader;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Reads logged mails from their tables
 */
class EmailLogEntryRepository implements EmailLogEntryRepositoryInterface
{
    /**
     * @param EntryLoader $entryLoader
     * @param ResourceConnection $resourceConnection
     * @param AttachmentLoader $attachmentLoader
     */
    public function __construct(
        private readonly EntryLoader $entryLoader,
        private readonly ResourceConnection $resourceConnection,
        private readonly AttachmentLoader $attachmentLoader
    ) {
    }

    /**
     * @inheritDoc
     */
    public function get(int $entryId): EmailLogEntryInterface
    {
        return $this->first(EntryTable::ID, $entryId)
            ?? throw new NoSuchEntityException(__('The email log entry with ID "%1" does not exist.', $entryId));
    }

    /**
     * @inheritDoc
     */
    public function getByActivityId(int $activityId): ?EmailLogEntryInterface
    {
        return $this->first(EntryTable::ACTIVITY_ID, $activityId);
    }

    /**
     * @inheritDoc
     */
    public function getContent(int $entryId): ?string
    {
        $connection = $this->resourceConnection->getConnection();
        $contents = $connection->fetchCol(
            $connection->select()
                ->from($this->resourceConnection->getTableName(EntryTable::TABLE), [EntryTable::CONTENT])
                ->where(EntryTable::ID . ' = ?', $entryId)
        );
        $content = $contents[0] ?? null;

        return is_string($content) ? $content : null;
    }

    /**
     * @inheritDoc
     */
    public function getAttachment(int $attachmentId): EmailAttachmentInterface
    {
        return $this->attachmentLoader->get($attachmentId)
            ?? throw new NoSuchEntityException(
                __('The email attachment with ID "%1" does not exist.', $attachmentId)
            );
    }

    /**
     * @inheritDoc
     */
    public function getAttachmentContent(int $attachmentId): ?string
    {
        $connection = $this->resourceConnection->getConnection();
        $contents = $connection->fetchCol(
            $connection->select()
                ->from(
                    $this->resourceConnection->getTableName(EntryTable::ATTACHMENT_TABLE),
                    [EntryTable::ATTACHMENT_CONTENT]
                )
                ->where(EntryTable::ATTACHMENT_ID . ' = ?', $attachmentId)
        );
        $content = $contents[0] ?? null;

        return is_string($content) ? $content : null;
    }

    /**
     * The one mail whose column holds the value, or null
     *
     * @param string $column
     * @param int $value
     * @return EmailLogEntryInterface|null
     */
    private function first(string $column, int $value): ?EmailLogEntryInterface
    {
        $select = $this->entryLoader->select()
            ->where(sprintf('%s.%s = ?', EntryLoader::ALIAS, $column), $value)
            ->limit(1);

        return $this->entryLoader->load($select)[0] ?? null;
    }
}
