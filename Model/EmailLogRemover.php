<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model;

use Hryvinskyi\ActivityLog\Api\ActivityRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogRemoverInterface;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailLogger\Model\Storage\JournalLinks;
use Magento\Framework\App\ResourceConnection;

/**
 * Removes logged mails by id, without loading them
 *
 * A journaled mail is removed by deleting its activity: the mail table's foreign key to the journal removes the mail
 * and its addresses with it. A mail read as one the journal never recorded is deleted on its own, but only while it
 * is still unlinked: another process may link it to a new activity after it was read, and such a mail is removed
 * through that activity like any journaled one, so neither the mail nor its activity is left behind. Each mail is
 * counted once.
 */
class EmailLogRemover implements EmailLogRemoverInterface
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param ActivityRepositoryInterface $activityRepository
     * @param JournalLinks $links
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ActivityRepositoryInterface $activityRepository,
        private readonly JournalLinks $links
    ) {
    }

    /**
     * @inheritDoc
     */
    public function remove(array $entryIds): int
    {
        $entryIds = array_values(array_unique(array_filter($entryIds, static fn (int $id): bool => $id > 0)));
        if ($entryIds === []) {
            return 0;
        }

        $links = $this->links->of($entryIds);
        $unjournaled = array_keys(array_filter($links, static fn (?int $activityId): bool => $activityId === null));
        $removed = $unjournaled === [] ? 0 : $this->resourceConnection->getConnection()->delete(
            $this->resourceConnection->getTableName(EntryTable::TABLE),
            [EntryTable::ID . ' IN (?)' => $unjournaled, EntryTable::ACTIVITY_ID . ' IS NULL']
        );
        $linkedMeanwhile = $removed === count($unjournaled) ? [] : $this->links->of($unjournaled);
        $activityIds = array_values(array_unique(array_filter(
            [...array_values($links), ...array_values($linkedMeanwhile)],
            static fn (?int $activityId): bool => $activityId !== null
        )));

        return $removed + ($activityIds === [] ? 0 : $this->activityRepository->deleteByIds($activityIds));
    }
}
