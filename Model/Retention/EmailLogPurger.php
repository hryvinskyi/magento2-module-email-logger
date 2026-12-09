<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Retention;

use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\ActivityLog\Api\PurgerInterface;
use Hryvinskyi\EmailLogger\Api\ConfigInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Api\EmailLogRemoverInterface;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Keeps each store view's logged mails as long as that store view's settings say
 *
 * Mails that were sent or held back are kept for the store view's sent days, failed mails for its failed days; 0
 * keeps them. Store 0 reads the default scope, and so do mails of a store view that no longer exists, which are judged
 * in one more pass. Mails go with their activities. A failure while purging one store view is logged and the next
 * store view still runs.
 *
 * The count returned is of logged mails removed, which includes mails the journal never recorded.
 */
class EmailLogPurger implements PurgerInterface
{
    private const int DAY_SECONDS = 86_400;
    private const int BATCH_SIZE = 500;
    private const string SENT_AT_FORMAT = 'Y-m-d H:i:s';

    /**
     * The store id whose settings are the default scope's
     */
    private const int DEFAULT_SCOPE_STORE_ID = 0;

    /**
     * @param StoreManagerInterface $storeManager
     * @param ConfigInterface $config
     * @param EmailLogRemoverInterface $remover
     * @param MillisecondClockInterface $clock
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ConfigInterface $config,
        private readonly EmailLogRemoverInterface $remover,
        private readonly MillisecondClockInterface $clock,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function purge(): int
    {
        $now = intdiv($this->clock->nowMs(), 1000);
        $storeIds = [];
        foreach ($this->storeManager->getStores(true) as $store) {
            $storeIds[] = (int) $store->getId();
        }

        $removed = 0;
        foreach ($storeIds as $storeId) {
            $removed += $this->guarded(
                $storeId,
                fn (Select $select): Select => $select->where(EntryTable::STORE_ID . ' = ?', $storeId),
                $now
            );
        }

        return $removed + $this->guarded(
            self::DEFAULT_SCOPE_STORE_ID,
            fn (Select $select): Select => $storeIds === []
                ? $select
                : $select->where(EntryTable::STORE_ID . ' NOT IN (?)', $storeIds),
            $now
        );
    }

    /**
     * Purge the mails the filter selects by the days of the store view's settings; a failure is logged
     *
     * @param int $settingsStoreId The store view whose settings apply
     * @param callable(Select):Select $filter Narrows a select to the mails judged by those settings
     * @param int $now Seconds since the Unix epoch
     * @return int Mails removed
     */
    private function guarded(int $settingsStoreId, callable $filter, int $now): int
    {
        try {
            $removed = 0;
            foreach (EmailStatus::cases() as $status) {
                $days = match ($status) {
                    EmailStatus::Sent, EmailStatus::NotSent => $this->config->getSentRetentionDays($settingsStoreId),
                    EmailStatus::Failed => $this->config->getFailedRetentionDays($settingsStoreId),
                };
                if ($days > 0) {
                    $removed += $this->removeOlderThan($filter, $status, $now - $days * self::DAY_SECONDS);
                }
            }

            return $removed;
        } catch (\Throwable $exception) {
            $this->logger->error(
                'Logged emails past their retention could not be removed.',
                ['store_id' => $settingsStoreId, 'exception' => $exception]
            );

            return 0;
        }
    }

    /**
     * Remove the selected mails of a status sent before the cut-off, in batches
     *
     * @param callable(Select):Select $filter
     * @param EmailStatus $status
     * @param int $cutOff Seconds since the Unix epoch
     * @return int Mails removed
     */
    private function removeOlderThan(callable $filter, EmailStatus $status, int $cutOff): int
    {
        $connection = $this->resourceConnection->getConnection();
        $removed = 0;
        $afterId = 0;
        do {
            $select = $connection->select()
                ->from($this->resourceConnection->getTableName(EntryTable::TABLE), [EntryTable::ID])
                ->where(EntryTable::STATUS . ' = ?', $status->value)
                ->where(EntryTable::SENT_AT . ' < ?', gmdate(self::SENT_AT_FORMAT, $cutOff))
                ->where(EntryTable::ID . ' > ?', $afterId)
                ->order(EntryTable::ID . ' ' . Select::SQL_ASC)
                ->limit(self::BATCH_SIZE);
            $ids = array_values(array_map(
                static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
                $connection->fetchCol($filter($select))
            ));
            if ($ids !== []) {
                $afterId = (int) max($ids);
                $removed += $this->remover->remove($ids);
            }
        } while (count($ids) === self::BATCH_SIZE);

        return $removed;
    }
}
