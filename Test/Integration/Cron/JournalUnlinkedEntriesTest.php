<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Cron;

use Hryvinskyi\ActivityLog\Model\Config as ActivityLogConfig;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Cron\Model\ConfigInterface as CronConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * A logged mail without an activity is journaled by the scheduled job as soon as the journal takes activities: each
 * such mail once, however often the job runs; while the journal is switched off the job changes nothing
 *
 * The job is run the way the cron runs it: its class and method are read from the store's cron configuration, and
 * outside a test transaction, as the cron runs it: the backfill completes each mail in a transaction of its own and
 * refuses to run inside another one. The test's mails, and every activity named after their subjects, are removed
 * when the test ends.
 *
 * @phpstan-type Row array<string, mixed>
 */
#[DbIsolation(false)]
class JournalUnlinkedEntriesTest extends TestCase
{
    private const JOB = 'hryvinskyi_email_logger_journal_unlinked_entries';
    private const ACTIVITY_TABLE = 'hryvinskyi_activity_log';
    private const ENCODED_HTML = "<p style=3D\"color: red\">Thank you=\r\n for your order</p>";

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var ResourceConnection|null
     */
    private ?ResourceConnection $resourceConnection = null;

    /**
     * The subjects of the mails the test stored
     *
     * @var list<string>|null
     */
    private ?array $subjects = null;

    protected function setUp(): void
    {
        $this->resourceConnection = self::service(ResourceConnection::class);
        $this->subjects = [];
    }

    protected function tearDown(): void
    {
        if ($this->subjects() === []) {
            return;
        }
        $connection = $this->resourceConnection()->getConnection();
        $connection->delete(
            $this->resourceConnection()->getTableName(EntryTable::TABLE),
            [EntryTable::SUBJECT . ' IN (?)' => $this->subjects()]
        );
        $connection->delete(
            $this->resourceConnection()->getTableName(self::ACTIVITY_TABLE),
            ['action IN (?)' => $this->subjects()]
        );
    }

    #[Config(ActivityLogConfig::XML_PATH_ENABLED, '1')]
    public function testEachMailWithoutAnActivityIsJournaledOnceAndALaterRunAddsNothing(): void
    {
        $subjects = ['Cron backfill ' . bin2hex(random_bytes(4)), 'Cron backfill ' . bin2hex(random_bytes(4))];
        $entryIds = array_map($this->legacyEntry(...), $subjects);

        $this->runJob();

        $links = array_map($this->linkOf(...), $entryIds);
        foreach ($subjects as $index => $subject) {
            self::assertSame(
                [['action' => $subject, 'correlation_id' => $links[$index][EntryTable::CORRELATION_ID]]],
                $this->activitiesNamed($subject),
                'The mail is journaled once, and linked to that activity.'
            );
        }

        $this->runJob();

        self::assertSame($links, array_map($this->linkOf(...), $entryIds));
        self::assertSame(
            [1, 1],
            array_map(fn (string $subject): int => count($this->activitiesNamed($subject)), $subjects)
        );
    }

    #[Config(ActivityLogConfig::XML_PATH_ENABLED, '0')]
    public function testWhileTheJournalIsOffTheJobChangesNothing(): void
    {
        $subject = 'Cron backfill ' . bin2hex(random_bytes(4));
        $entryId = $this->legacyEntry($subject, self::ENCODED_HTML);
        $before = $this->rowOf($entryId);

        $this->runJob();

        self::assertSame($before, $this->rowOf($entryId));
        self::assertNull($before[EntryTable::ACTIVITY_ID]);
        self::assertSame([], $this->activitiesNamed($subject));
        self::assertSame(0, $this->addressRowsOf($entryId));
    }

    /**
     * Run the job as the store's cron configuration declares it
     *
     * @return void
     */
    private function runJob(): void
    {
        $jobs = self::service(CronConfigInterface::class)->getJobs();
        self::assertIsArray($jobs['default'] ?? null);
        $job = $jobs['default'][self::JOB] ?? null;
        self::assertIsArray($job, 'The job is scheduled in the default group.');
        self::assertIsString($job['instance'] ?? null);
        self::assertIsString($job['method'] ?? null);
        $instance = Bootstrap::getObjectManager()->create($job['instance']);
        self::assertIsObject($instance);
        $run = [$instance, $job['method']];
        self::assertIsCallable($run);

        $run();
    }

    /**
     * Store a mail the way it was logged before the journal: no activity, no address rows, no content type
     *
     * @param string $subject
     * @param string|null $content
     * @return int
     */
    private function legacyEntry(string $subject, ?string $content = null): int
    {
        $connection = $this->resourceConnection()->getConnection();
        self::assertInstanceOf(Mysql::class, $connection);
        $table = $this->resourceConnection()->getTableName(EntryTable::TABLE);
        $this->subjects = [...$this->subjects(), $subject];
        $connection->insert($table, [
            EntryTable::SENDER => 'Store <store@example.com>',
            EntryTable::RECIPIENTS => 'Jane Doe <jane@example.com>',
            EntryTable::SUBJECT => $subject,
            EntryTable::CONTENT => $content,
            EntryTable::STORE_ID => 1,
            EntryTable::STATUS => 'sent',
            EntryTable::SENT_AT => '2025-03-04 05:06:07',
        ]);
        $id = $connection->lastInsertId($table);
        self::assertIsNumeric($id);

        return (int) $id;
    }

    /**
     * The stored row of a mail
     *
     * @param int $entryId
     * @return Row
     */
    private function rowOf(int $entryId): array
    {
        $connection = $this->resourceConnection()->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(EntryTable::TABLE))
                ->where(EntryTable::ID . ' = ?', $entryId)
        );
        self::assertIsArray($row);

        return array_combine(array_map('strval', array_keys($row)), array_values($row));
    }

    /**
     * The activity and operation a mail is linked to
     *
     * @param int $entryId
     * @return array{activity_id: mixed, correlation_id: mixed}
     */
    private function linkOf(int $entryId): array
    {
        $row = $this->rowOf($entryId);
        self::assertIsNumeric($row[EntryTable::ACTIVITY_ID], 'The mail is linked to an activity.');

        return [
            EntryTable::ACTIVITY_ID => $row[EntryTable::ACTIVITY_ID],
            EntryTable::CORRELATION_ID => $row[EntryTable::CORRELATION_ID],
        ];
    }

    /**
     * The activities named after a subject, with the operation each belongs to
     *
     * @param string $subject
     * @return list<Row>
     */
    private function activitiesNamed(string $subject): array
    {
        $connection = $this->resourceConnection()->getConnection();
        $rows = [];
        foreach ($connection->fetchAll(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(self::ACTIVITY_TABLE), ['action', 'correlation_id'])
                ->where('action = ?', $subject)
        ) as $row) {
            self::assertIsArray($row);
            $rows[] = array_combine(array_map('strval', array_keys($row)), array_values($row));
        }

        return $rows;
    }

    /**
     * How many address rows a mail has
     *
     * @param int $entryId
     * @return int
     */
    private function addressRowsOf(int $entryId): int
    {
        $connection = $this->resourceConnection()->getConnection();

        return (int) $connection->fetchOne(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(EntryTable::ADDRESS_TABLE), ['COUNT(*)'])
                ->where(EntryTable::ADDRESS_ENTRY_ID . ' = ?', $entryId)
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function service(string $class): object
    {
        $service = Bootstrap::getObjectManager()->get($class);
        self::assertInstanceOf($class, $service);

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
     * The subjects of the mails the test stored
     *
     * @return list<string>
     */
    private function subjects(): array
    {
        return $this->subjects ?? self::fail('The subjects are reset before each test.');
    }
}
