<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Loads the files of logged mails without their bytes
 *
 * Every read here names its columns and never the bytes: a file can hold up to 16 MB, and listing it must not pull
 * them into PHP. Whether the bytes were saved is computed by the database.
 */
class AttachmentLoader
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param EntryHydrator $hydrator
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly EntryHydrator $hydrator
    ) {
    }

    /**
     * The files of the given mails, by mail id, each list in the order the mail held them; one query for all
     *
     * @param list<int> $entryIds
     * @return array<int, list<EmailAttachmentInterface>>
     */
    public function ofEntries(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        $select = $this->select()
            ->where(EntryTable::ATTACHMENT_ENTRY_ID . ' IN (?)', $entryIds)
            ->order(EntryTable::ATTACHMENT_ID . ' ' . Select::SQL_ASC);

        $attachments = [];
        /** @var array<string,mixed> $row */
        foreach ($this->resourceConnection->getConnection()->fetchAll($select) as $row) {
            $entryId = $row[EntryTable::ATTACHMENT_ENTRY_ID] ?? null;
            if (!is_numeric($entryId)) {
                continue;
            }

            $attachments[(int) $entryId][] = $this->hydrator->attachment($row);
        }

        return $attachments;
    }

    /**
     * One stored file, or null when no file has that id
     *
     * @param int $attachmentId
     * @return EmailAttachmentInterface|null
     */
    public function get(int $attachmentId): ?EmailAttachmentInterface
    {
        $select = $this->select()
            ->where(EntryTable::ATTACHMENT_ID . ' = ?', $attachmentId)
            ->limit(1);
        /** @var array<string,mixed>|false $row */
        $row = $this->resourceConnection->getConnection()->fetchRow($select);

        return is_array($row) ? $this->hydrator->attachment($row) : null;
    }

    /**
     * A select over the file table that reads every column but the bytes
     *
     * @return Select
     */
    private function select(): Select
    {
        return $this->resourceConnection->getConnection()->select()->from(
            $this->resourceConnection->getTableName(EntryTable::ATTACHMENT_TABLE),
            [
                EntryTable::ATTACHMENT_ID,
                EntryTable::ATTACHMENT_ENTRY_ID,
                EntryTable::ATTACHMENT_FILE_NAME,
                EntryTable::ATTACHMENT_CONTENT_TYPE,
                EntryTable::ATTACHMENT_DISPOSITION,
                EntryTable::ATTACHMENT_CONTENT_ID,
                EntryTable::ATTACHMENT_SIZE,
                EntryHydrator::IS_SAVED => sprintf('(%s IS NOT NULL)', EntryTable::ATTACHMENT_CONTENT),
            ]
        );
    }
}
