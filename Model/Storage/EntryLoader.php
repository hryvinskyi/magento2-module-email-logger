<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;

/**
 * Loads logged mails without their content
 *
 * A caller narrows the select this class starts; the content column is never part of it. The addresses of every mail
 * loaded are read in one query, and their files, without the files' bytes, in one more.
 */
class EntryLoader
{
    /**
     * Alias of the mail table in the select
     */
    public const string ALIAS = 'entry';

    /**
     * @param ResourceConnection $resourceConnection
     * @param EntryHydrator $hydrator
     * @param AttachmentLoader $attachmentLoader
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly EntryHydrator $hydrator,
        private readonly AttachmentLoader $attachmentLoader
    ) {
    }

    /**
     * A select over the mail table that reads every column but the content, aliased as ALIAS
     *
     * @return Select
     */
    public function select(): Select
    {
        $alias = self::ALIAS;

        return $this->connection()->select()->from(
            [$alias => $this->resourceConnection->getTableName(EntryTable::TABLE)],
            [
                EntryTable::ID,
                EntryTable::ACTIVITY_ID,
                EntryTable::CORRELATION_ID,
                EntryTable::SENDER,
                EntryTable::RECIPIENTS,
                EntryTable::CC,
                EntryTable::BCC,
                EntryTable::SUBJECT,
                EntryTable::CONTENT_TYPE,
                EntryTable::STORE_ID,
                EntryTable::STATUS,
                EntryTable::STATUS_MESSAGE,
                EntryTable::SENT_AT,
                EntryTable::RESENT_FROM_ID,
                EntryHydrator::HAS_CONTENT => sprintf('(%s.%s IS NOT NULL)', $alias, EntryTable::CONTENT),
            ]
        );
    }

    /**
     * The mails the select finds, in its order, each with its addresses and files
     *
     * @param Select $select A select started by select()
     * @return list<EmailLogEntryInterface>
     */
    public function load(Select $select): array
    {
        /** @var list<array<string,mixed>> $rows */
        $rows = $this->connection()->fetchAll($select);
        if ($rows === []) {
            return [];
        }

        $entryIds = array_map($this->idOf(...), $rows);
        $addresses = $this->addressesOf($entryIds);
        $attachments = $this->attachmentLoader->ofEntries($entryIds);

        return array_map(
            fn (array $row): EmailLogEntryInterface => $this->hydrator->entry(
                $row,
                $addresses[$this->idOf($row)] ?? [],
                $attachments[$this->idOf($row)] ?? []
            ),
            $rows
        );
    }

    /**
     * The id of a mail row
     *
     * @param array<string,mixed> $row
     * @return int
     */
    private function idOf(array $row): int
    {
        $id = $row[EntryTable::ID] ?? null;

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * The addresses of the given mails, by mail id, each list in the order it was stored
     *
     * @param list<int> $entryIds
     * @return array<int, list<EmailAddressInterface>>
     */
    private function addressesOf(array $entryIds): array
    {
        $connection = $this->connection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName(EntryTable::ADDRESS_TABLE))
            ->where(EntryTable::ADDRESS_ENTRY_ID . ' IN (?)', $entryIds)
            ->order(EntryTable::ADDRESS_ID . ' ' . Select::SQL_ASC);

        $addresses = [];
        /** @var array<string,mixed> $row */
        foreach ($connection->fetchAll($select) as $row) {
            $entryId = $row[EntryTable::ADDRESS_ENTRY_ID] ?? null;
            if (!is_numeric($entryId)) {
                continue;
            }

            $addresses[(int) $entryId][] = $this->hydrator->address($row);
        }

        return $addresses;
    }

    /**
     * The database connection of the mail tables
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resourceConnection->getConnection();
    }
}
