<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\RecipientEntriesInterface;
use Hryvinskyi\EmailLogger\Model\Storage\EntryLoader;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Finds the logged mails that named a mailbox as a person, through the address table, which is indexed by address
 */
class RecipientEntries implements RecipientEntriesInterface
{
    private const string ADDRESS_ALIAS = 'address';

    /**
     * @param ResourceConnection $resourceConnection
     * @param EntryLoader $entryLoader
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly EntryLoader $entryLoader
    ) {
    }

    /**
     * @inheritDoc
     */
    public function count(string $email, array $excludedStoreIds = []): int
    {
        $select = $this->received($email, $excludedStoreIds)
            ->columns([
                'entries' => sprintf('COUNT(DISTINCT %s.%s)', self::ADDRESS_ALIAS, EntryTable::ADDRESS_ENTRY_ID),
            ]);
        $count = $this->resourceConnection->getConnection()->fetchOne($select);

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * @inheritDoc
     */
    public function ids(string $email, array $excludedStoreIds = []): array
    {
        $select = $this->received($email, $excludedStoreIds)
            ->distinct()
            ->columns([EntryTable::ADDRESS_ENTRY_ID => self::ADDRESS_ALIAS . '.' . EntryTable::ADDRESS_ENTRY_ID])
            ->order(self::ADDRESS_ALIAS . '.' . EntryTable::ADDRESS_ENTRY_ID . ' ' . Select::SQL_ASC);

        return array_values(array_map(
            static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
            $this->resourceConnection->getConnection()->fetchCol($select)
        ));
    }

    /**
     * @inheritDoc
     */
    public function find(string $email, array $excludedStoreIds = []): array
    {
        $entry = EntryLoader::ALIAS;
        $received = $this->received($email, $excludedStoreIds)
            ->distinct()
            ->columns([EntryTable::ADDRESS_ENTRY_ID => self::ADDRESS_ALIAS . '.' . EntryTable::ADDRESS_ENTRY_ID]);
        $select = $this->entryLoader->select()
            ->where(sprintf('%s.%s IN ?', $entry, EntryTable::ID), $received)
            ->order([
                sprintf('%s.%s %s', $entry, EntryTable::SENT_AT, Select::SQL_DESC),
                sprintf('%s.%s %s', $entry, EntryTable::ID, Select::SQL_DESC),
            ]);

        return $this->entryLoader->load($select);
    }

    /**
     * Address rows naming the mailbox as a person, of mails outside the excluded store views, with no columns yet
     *
     * An empty address names no mailbox and matches nothing.
     *
     * @param string $email
     * @param list<int> $excludedStoreIds
     * @return Select
     */
    private function received(string $email, array $excludedStoreIds): Select
    {
        $connection = $this->resourceConnection->getConnection();
        $address = self::ADDRESS_ALIAS;
        $entry = 'received_entry';
        $select = $connection->select()
            ->from([$address => $this->resourceConnection->getTableName(EntryTable::ADDRESS_TABLE)], [])
            ->join(
                [$entry => $this->resourceConnection->getTableName(EntryTable::TABLE)],
                sprintf('%s.%s = %s.%s', $entry, EntryTable::ID, $address, EntryTable::ADDRESS_ENTRY_ID),
                []
            )
            ->where(sprintf('%s.%s = ?', $address, EntryTable::ADDRESS_EMAIL), mb_strtolower(trim($email)))
            ->where(
                sprintf('%s.%s IN (?)', $address, EntryTable::ADDRESS_ROLE),
                array_map(
                    static fn (AddressRole $role): string => $role->value,
                    array_filter(AddressRole::cases(), static fn (AddressRole $role): bool => $role->namesAPerson())
                )
            );

        if ($excludedStoreIds !== []) {
            $select->where(sprintf('%s.%s NOT IN (?)', $entry, EntryTable::STORE_ID), $excludedStoreIds);
        }

        return $select;
    }
}
