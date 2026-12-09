<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Magento\Framework\App\ResourceConnection;

/**
 * Reads which activity each logged mail is journaled as
 *
 * The rows are read for update: the latest committed link is read even inside a transaction that has read them
 * before, and inside a transaction no other process can link them until it ends.
 */
class JournalLinks
{
    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(private readonly ResourceConnection $resourceConnection)
    {
    }

    /**
     * The activity each of the given mails is linked to, or null for a mail the journal has not recorded
     *
     * @param list<int> $entryIds
     * @return array<int, int|null> By entry id; a mail that is not logged is left out
     */
    public function of(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection();
        $links = [];
        foreach ($connection->fetchPairs(
            $connection->select()
                ->from(
                    $this->resourceConnection->getTableName(EntryTable::TABLE),
                    [EntryTable::ID, EntryTable::ACTIVITY_ID]
                )
                ->where(EntryTable::ID . ' IN (?)', $entryIds)
                ->forUpdate(true)
        ) as $entryId => $activityId) {
            $links[(int) $entryId] = is_numeric($activityId) ? (int) $activityId : null;
        }

        return $links;
    }
}
