<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model\Retention;

use Hryvinskyi\ActivityLog\Cron\ApplyRetention;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Config;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The retention job removes each store view's logged mails past that store view's days, with their activities, and
 * reports how many it removed
 *
 * Mails that were sent or held back are kept for the sent days, failed mails for the failed days; 0 days keeps them.
 * Store 0 and store views that no longer exist follow the default scope. The days are stored in the configuration
 * table inside the test's transaction and the configuration is reloaded, so the store view inherits nothing it was
 * not given; the log is emptied first, so the job's count is the test's own.
 */
#[DbIsolation(true)]
class EmailLogPurgerTest extends TestCase
{
    private const STORE_ID = 1;
    private const DELETED_STORE_ID = 9999;

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var ResourceConnection|null
     */
    private ?ResourceConnection $resourceConnection = null;

    /**
     * @var EmailEntries|null
     */
    private ?EmailEntries $entries = null;

    protected function setUp(): void
    {
        $this->resourceConnection = self::service(ResourceConnection::class);
        $this->entries = self::created(EmailEntries::class);
    }

    protected function tearDown(): void
    {
        self::service(ReinitableConfigInterface::class)->reinit();
    }

    public function testEachStoreViewsEntriesPastItsDaysAreRemovedWithTheirActivities(): void
    {
        $connection = $this->resourceConnection()->getConnection();
        $connection->delete($this->resourceConnection()->getTableName(EntryTable::TABLE));
        $this->days(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0, sent: '10', failed: '0');
        $this->days(ScopeInterface::SCOPE_STORES, self::STORE_ID, sent: '30', failed: '90');
        self::service(ReinitableConfigInterface::class)->reinit();

        $expired = [
            $this->entry(self::STORE_ID, EmailStatus::Sent, 31),
            $this->entry(self::STORE_ID, EmailStatus::NotSent, 31),
            $this->entry(self::STORE_ID, EmailStatus::Failed, 91),
            $this->entry(0, EmailStatus::Sent, 20),
        ];
        $kept = [
            $this->entry(self::STORE_ID, EmailStatus::Sent, 29),
            $this->entry(self::STORE_ID, EmailStatus::NotSent, 29),
            $this->entry(self::STORE_ID, EmailStatus::Failed, 31),
            $this->entry(0, EmailStatus::Sent, 5),
            $this->entry(0, EmailStatus::Failed, 3650),
        ];
        $expiredUnderADeletedStoreView = $this->unjournaledEntry(self::DELETED_STORE_ID, 20);
        $keptUnderADeletedStoreView = $this->unjournaledEntry(self::DELETED_STORE_ID, 5);

        $reports = $this->runRetention();

        self::assertSame(['Activity log retention: email_log removed 5 activities.'], $reports);
        self::assertSame(
            [$keptUnderADeletedStoreView, ...array_column($kept, 0)],
            $this->remainingEntries([
                $expiredUnderADeletedStoreView,
                $keptUnderADeletedStoreView,
                ...array_column($expired, 0),
                ...array_column($kept, 0),
            ])
        );
        self::assertSame(
            array_column($kept, 1),
            $this->remainingActivities([...array_column($expired, 1), ...array_column($kept, 1)])
        );
    }

    /**
     * Run the retention job and return what it reported about logged mails
     *
     * The job reports how many entries each purger removed and swallows a purger's failure, so a failure is reported
     * too.
     *
     * @return list<string>
     */
    private function runRetention(): array
    {
        $reports = [];
        $logger = $this->createMock(LoggerInterface::class);
        $record = static function (string|\Stringable $message) use (&$reports): void {
            if (str_contains((string) $message, 'email_log')) {
                $reports[] = (string) $message;
            }
        };
        $logger->method('info')->willReturnCallback($record);
        $logger->method('error')->willReturnCallback($record);

        self::created(ApplyRetention::class, ['logger' => $logger])->execute();

        return $reports;
    }

    /**
     * Store the sent and failed days of a scope
     *
     * @param string $scope
     * @param int $scopeId
     * @param string $sent
     * @param string $failed
     * @return void
     */
    private function days(string $scope, int $scopeId, string $sent, string $failed): void
    {
        $connection = $this->resourceConnection()->getConnection();
        $table = $this->resourceConnection()->getTableName('core_config_data');
        foreach ([Config::XML_PATH_SENT_DAYS => $sent, Config::XML_PATH_FAILED_DAYS => $failed] as $path => $value) {
            $connection->insertOnDuplicate(
                $table,
                ['scope' => $scope, 'scope_id' => $scopeId, 'path' => $path, 'value' => $value],
                ['value']
            );
        }
    }

    /**
     * A journaled mail sent the given number of days ago
     *
     * @param int $storeId
     * @param EmailStatus $status
     * @param int $daysAgo
     * @return array{int, int} The entry id and its activity id
     */
    private function entry(int $storeId, EmailStatus $status, int $daysAgo): array
    {
        return $this->entries()->journaled($this->entries()->mail(
            storeId: $storeId,
            sentAt: $this->daysAgo($daysAgo),
            status: $status
        ));
    }

    /**
     * A mail without an activity, sent the given number of days ago
     *
     * @param int $storeId
     * @param int $daysAgo
     * @return int
     */
    private function unjournaledEntry(int $storeId, int $daysAgo): int
    {
        return $this->entries()->unjournaled(
            $this->entries()->mail(storeId: $storeId, sentAt: $this->daysAgo($daysAgo))
        );
    }

    /**
     * A moment the given number of days (and one hour more) ago, in UTC
     *
     * @param int $days
     * @return string
     */
    private function daysAgo(int $days): string
    {
        return gmdate('Y-m-d H:i:s', time() - $days * 86400 - 3600);
    }

    /**
     * Those of the entries still stored, in the order given
     *
     * @param list<int> $entryIds
     * @return list<int>
     */
    private function remainingEntries(array $entryIds): array
    {
        $connection = $this->resourceConnection()->getConnection();
        $stored = array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $connection->fetchCol(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(EntryTable::TABLE), [EntryTable::ID])
                ->where(EntryTable::ID . ' IN (?)', $entryIds)
        ));

        return array_values(array_filter($entryIds, static fn (int $id): bool => in_array($id, $stored, true)));
    }

    /**
     * Those of the activities still in the journal, in the order given
     *
     * @param list<int> $activityIds
     * @return list<int>
     */
    private function remainingActivities(array $activityIds): array
    {
        $connection = $this->resourceConnection()->getConnection();
        $stored = array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $connection->fetchCol(
            $connection->select()
                ->from($this->resourceConnection()->getTableName('hryvinskyi_activity_log'), ['entity_id'])
                ->where('entity_id IN (?)', $activityIds)
        ));

        return array_values(array_filter($activityIds, static fn (int $id): bool => in_array($id, $stored, true)));
    }

    /**
     * A new object from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @param array<string, mixed> $arguments
     * @return T
     */
    private static function created(string $type, array $arguments = []): object
    {
        $object = Bootstrap::getObjectManager()->create($type, $arguments);
        self::assertInstanceOf($type, $object);

        return $object;
    }

    /**
     * A service from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private static function service(string $type): object
    {
        $service = Bootstrap::getObjectManager()->get($type);
        self::assertInstanceOf($type, $service);

        return $service;
    }

    /**
     * @return ResourceConnection
     */
    private function resourceConnection(): ResourceConnection
    {
        return $this->resourceConnection ?? self::fail('The resource connection is set before each test.');
    }

    /**
     * @return EmailEntries
     */
    private function entries(): EmailEntries
    {
        return $this->entries ?? self::fail('The entries are set before each test.');
    }
}
