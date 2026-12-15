<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model\Migration;

use Hryvinskyi\ActivityLog\Api\Data\ActorType;
use Hryvinskyi\ActivityLog\Model\Config as ActivityLogConfig;
use Hryvinskyi\EmailLogger\Api\ConfigInterface;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\RecipientEntriesInterface;
use Hryvinskyi\EmailLogger\Model\Config;
use Hryvinskyi\EmailLogger\Model\Migration\JournalBackfill;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyActivity;
use Hryvinskyi\EmailLogger\Model\Migration\SettingsMigration;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * An installation that logged mails before the journal existed is upgraded: its settings are copied to the module's
 * own section and stay at their old paths too, and every logged mail gets an activity, its addresses one by one and
 * its content decoded
 *
 * The migrations run in the order the upgrade runs them, against the real configuration, log and journal tables, and
 * outside a test transaction, as the upgrade runs them: the backfill completes each mail in a transaction of its own
 * and refuses to run inside another one. The module's settings at both paths are removed before and after each test;
 * the test's mails and the activities they are linked to are removed when it ends, and the configuration the
 * migration reloaded is reloaded again.
 *
 * @phpstan-type Row array<string, mixed>
 */
#[DbIsolation(false)]
class UpgradeFrom110Test extends TestCase
{
    private const STORE_ID = 1;
    private const DELETED_STORE_ID = 9999;
    private const CONFIG_TABLE = 'core_config_data';
    private const ACTIVITY_TABLE = 'hryvinskyi_activity_log';
    private const OLD_SECTION = 'system/hryvinskyi_email_log/';
    private const ENCODED_HTML = "<html><body><p style=3D\"color: red\">Thank you=\r\n"
        . ' for your order</p></body></html>';
    private const DECODED_HTML = '<html><body><p style="color: red">Thank you for your order</p></body></html>';
    private const MULTIPART_WITHOUT_TEXT = "--Boundary-M\r\n"
        . "Content-Type: application/pdf; name=invoice.pdf\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "Content-Disposition: attachment; filename=invoice.pdf\r\n"
        . "\r\n"
        . "JVBERi0xLjQKJcOkw7zDtsOfCg==\r\n"
        . "--Boundary-M--\r\n";

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var ResourceConnection|null
     */
    private ?ResourceConnection $resourceConnection = null;

    /**
     * The mails the test stored
     *
     * @var list<int>|null
     */
    private ?array $entryIds = null;

    protected function setUp(): void
    {
        $this->resourceConnection = self::service(ResourceConnection::class);
        $this->entryIds = [];
        $this->removeSettings();
    }

    protected function tearDown(): void
    {
        $connection = $this->resourceConnection()->getConnection();
        if ($this->entryIds() !== []) {
            $entryTable = $this->resourceConnection()->getTableName(EntryTable::TABLE);
            $activityIds = $connection->fetchCol(
                $connection->select()
                    ->from($entryTable, [EntryTable::ACTIVITY_ID])
                    ->where(EntryTable::ID . ' IN (?)', $this->entryIds())
                    ->where(EntryTable::ACTIVITY_ID . ' IS NOT NULL')
            );
            $connection->delete($entryTable, [EntryTable::ID . ' IN (?)' => $this->entryIds()]);
            if ($activityIds !== []) {
                $connection->delete(
                    $this->resourceConnection()->getTableName(self::ACTIVITY_TABLE),
                    ['entity_id IN (?)' => $activityIds]
                );
            }
        }
        $this->removeSettings();
        self::service(ReinitableConfigInterface::class)->reinit();
    }

    public function testSettingsAndMailsLoggedBeforeTheJournalAreCarriedOverAndASecondRunChangesNothing(): void
    {
        $this->oldSetting('email_logging_enabled', '1', '0');
        $this->oldSetting('logging_errors_enabled', '0', '1');
        $this->oldSetting('save_email_content_enabled', '0', '1');
        $this->oldSetting('email_log_sent_ttl', '15', '45');
        $this->oldSetting('email_log_failed_ttl', '60', '120');
        $this->setting(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0, Config::XML_PATH_FAILED_DAYS, '45');
        $order = $this->legacyEntry([
            EntryTable::SENDER => 'Store <store@example.com>',
            EntryTable::RECIPIENTS => 'Jane Doe <Jane@Example.com>, Doe, John <john@example.com>',
            EntryTable::CC => '<cc@example.com>',
            EntryTable::BCC => '',
            EntryTable::SUBJECT => 'Your order #100',
            EntryTable::CONTENT => self::ENCODED_HTML,
            EntryTable::STORE_ID => self::STORE_ID,
            EntryTable::STATUS => 'sent',
            EntryTable::SENT_AT => '2025-03-04 05:06:07',
        ]);
        $reset = $this->legacyEntry([
            EntryTable::SENDER => 'Store <store@example.com>',
            EntryTable::RECIPIENTS => '<lost@example.com>',
            EntryTable::SUBJECT => 'Password reset',
            EntryTable::STORE_ID => self::DELETED_STORE_ID,
            EntryTable::STATUS => 'failed',
            EntryTable::STATUS_MESSAGE => 'Transport error: connection refused',
            EntryTable::SENT_AT => '2025-02-01 00:00:00',
        ]);
        $invoice = $this->legacyEntry([
            EntryTable::SENDER => 'Store <store@example.com>',
            EntryTable::RECIPIENTS => '<billing@example.com>',
            EntryTable::SUBJECT => 'Your invoice',
            EntryTable::CONTENT => self::MULTIPART_WITHOUT_TEXT,
            EntryTable::STORE_ID => self::STORE_ID,
            EntryTable::STATUS => 'sent',
            EntryTable::SENT_AT => '2025-03-05 00:00:00',
        ]);
        $oldSettings = $this->storedPaths(self::OLD_SECTION . '%');

        $this->upgrade();

        $config = self::service(ConfigInterface::class);
        self::assertSame(
            [true, false, false, 15, 45],
            $this->settingsOf($config, 0),
            'The default scope reads its old values; a value already at the new path stays.'
        );
        self::assertSame([false, true, true, 45, 120], $this->settingsOf($config, self::STORE_ID));
        self::assertCount(10, $oldSettings);
        self::assertSame(
            $oldSettings,
            $this->storedPaths(self::OLD_SECTION . '%'),
            'The old settings stay, so the version before can still read them.'
        );

        $orderActivity = $this->activityOf($order);
        self::assertSame(
            [
                'channel' => 'email',
                'action' => 'Your order #100',
                'outcome' => 'success',
                'message' => null,
                'actor_type' => ActorType::Anonymous->value,
                'actor_name' => LegacyActivity::UNKNOWN_ACTOR,
                'store_id' => (string) self::STORE_ID,
                'occurred_at_ms' => (string) (gmmktime(5, 6, 7, 3, 4, 2025) * 1000),
                'correlation_id' => $this->entry($order)[EntryTable::CORRELATION_ID],
            ],
            $orderActivity
        );
        $resetActivity = $this->activityOf($reset);
        self::assertSame(
            ['failure', 'Transport error: connection refused', null, (string) (gmmktime(0, 0, 0, 2, 1, 2025) * 1000)],
            [
                $resetActivity['outcome'],
                $resetActivity['message'],
                $resetActivity['store_id'],
                $resetActivity['occurred_at_ms'],
            ],
            'A store view that no longer exists is left off the activity.'
        );

        $repository = self::service(EmailLogEntryRepositoryInterface::class);
        self::assertSame(
            [
                [AddressRole::From, 'store@example.com', 'Store'],
                [AddressRole::To, 'jane@example.com', 'Jane Doe'],
                [AddressRole::To, 'john@example.com', 'Doe, John'],
                [AddressRole::Cc, 'cc@example.com', null],
            ],
            array_map(
                static fn (EmailAddressInterface $address): array => [
                    $address->getRole(),
                    $address->getEmail(),
                    $address->getName(),
                ],
                $repository->get($order)->getAddresses()
            )
        );
        $recipients = self::service(RecipientEntriesInterface::class);
        self::assertSame([$order], $recipients->ids('jane@example.com'));
        self::assertSame([$reset], $recipients->ids('lost@example.com'));

        self::assertSame(BodyType::Html, $repository->get($order)->getContentType());
        self::assertSame(self::DECODED_HTML, $repository->getContent($order));
        self::assertFalse($repository->get($reset)->hasContent());
        self::assertFalse(
            $repository->get($invoice)->hasContent(),
            'A multipart body without a text part is kept as no content.'
        );
        self::assertNull($repository->getContent($invoice));

        $snapshot = $this->snapshot([$order, $reset, $invoice]);
        $this->upgrade();
        self::assertSame($snapshot, $this->snapshot([$order, $reset, $invoice]));
    }

    public function testMailsTheJournalCouldNotTakeGetTheirAddressesAndContentAndAreJournaledByALaterRun(): void
    {
        $entryId = $this->legacyEntry([
            EntryTable::SENDER => 'Store <store@example.com>',
            EntryTable::RECIPIENTS => 'Jane Doe <jane@example.com>',
            EntryTable::SUBJECT => 'Your order #100',
            EntryTable::CONTENT => self::ENCODED_HTML,
            EntryTable::STORE_ID => self::STORE_ID,
            EntryTable::STATUS => 'sent',
            EntryTable::SENT_AT => '2025-03-04 05:06:07',
        ]);
        $journal = self::service(ReinitableConfigInterface::class);
        $backfill = self::service(JournalBackfill::class);

        $journal->setValue(ActivityLogConfig::XML_PATH_ENABLED, '0');
        $backfill->run();

        self::assertNull($this->entry($entryId)[EntryTable::ACTIVITY_ID]);
        self::assertSame([$entryId], self::service(RecipientEntriesInterface::class)->ids('jane@example.com'));
        self::assertSame(
            self::DECODED_HTML,
            self::service(EmailLogEntryRepositoryInterface::class)->getContent($entryId)
        );

        $journal->setValue(ActivityLogConfig::XML_PATH_ENABLED, '1');
        $backfill->run();

        self::assertSame(LegacyActivity::UNKNOWN_ACTOR, $this->activityOf($entryId)['actor_name']);
        self::assertCount(2, $this->addressRowsOf([$entryId]), 'The addresses are stored once.');
    }

    /**
     * Run the migrations in the order the upgrade runs them, with the journal switched on
     *
     * The settings migration reloads the configuration, so the journal is switched on after it.
     *
     * @return void
     */
    private function upgrade(): void
    {
        self::service(SettingsMigration::class)->run();
        self::service(ReinitableConfigInterface::class)->setValue(ActivityLogConfig::XML_PATH_ENABLED, '1');
        self::service(JournalBackfill::class)->run();
    }

    /**
     * Remove the module's settings at the old path and at its own section
     *
     * @return void
     */
    private function removeSettings(): void
    {
        foreach ([self::OLD_SECTION . '%', 'email_logger/%'] as $paths) {
            $this->resourceConnection()->getConnection()->delete(
                $this->resourceConnection()->getTableName(self::CONFIG_TABLE),
                ['path LIKE ?' => $paths]
            );
        }
    }

    /**
     * Store an old setting in the default scope and in the store view
     *
     * @param string $field
     * @param string $default
     * @param string $store
     * @return void
     */
    private function oldSetting(string $field, string $default, string $store): void
    {
        $this->setting(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0, self::OLD_SECTION . $field, $default);
        $this->setting(ScopeInterface::SCOPE_STORES, self::STORE_ID, self::OLD_SECTION . $field, $store);
    }

    /**
     * @param string $scope
     * @param int $scopeId
     * @param string $path
     * @param string $value
     * @return void
     */
    private function setting(string $scope, int $scopeId, string $path, string $value): void
    {
        $this->resourceConnection()->getConnection()->insert(
            $this->resourceConnection()->getTableName(self::CONFIG_TABLE),
            ['scope' => $scope, 'scope_id' => $scopeId, 'path' => $path, 'value' => $value]
        );
    }

    /**
     * Every setting of a store view, as the module reads it
     *
     * @param ConfigInterface $config
     * @param int $storeId
     * @return array{bool, bool, bool, int, int}
     */
    private function settingsOf(ConfigInterface $config, int $storeId): array
    {
        return [
            $config->isEnabled($storeId),
            $config->logsFailures($storeId),
            $config->savesContent($storeId),
            $config->getSentRetentionDays($storeId),
            $config->getFailedRetentionDays($storeId),
        ];
    }

    /**
     * The stored settings whose path is like the pattern, with scope and value
     *
     * @param string $pattern
     * @return list<Row>
     */
    private function storedPaths(string $pattern): array
    {
        $connection = $this->resourceConnection()->getConnection();

        return $this->rows($connection->fetchAll(
            $connection->select()
                ->from(
                    $this->resourceConnection()->getTableName(self::CONFIG_TABLE),
                    ['scope', 'scope_id', 'path', 'value']
                )
                ->where('path LIKE ?', $pattern)
                ->order(['path ASC', 'scope ASC', 'scope_id ASC'])
        ));
    }

    /**
     * Store a mail the way it was logged before the journal: no activity, no address rows, no content type
     *
     * @param array<string, string|int> $columns
     * @return int
     */
    private function legacyEntry(array $columns): int
    {
        $connection = $this->resourceConnection()->getConnection();
        self::assertInstanceOf(Mysql::class, $connection);
        $table = $this->resourceConnection()->getTableName(EntryTable::TABLE);
        $connection->insert($table, $columns);
        $id = $connection->lastInsertId($table);
        self::assertIsNumeric($id);
        $this->entryIds = [...$this->entryIds(), (int) $id];

        return (int) $id;
    }

    /**
     * The stored row of a mail
     *
     * @param int $entryId
     * @return Row
     */
    private function entry(int $entryId): array
    {
        $connection = $this->resourceConnection()->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(EntryTable::TABLE))
                ->where(EntryTable::ID . ' = ?', $entryId)
        );
        self::assertIsArray($row);

        return $this->rows([$row])[0];
    }

    /**
     * What the journal holds for the activity a mail is linked to
     *
     * @param int $entryId
     * @return Row
     */
    private function activityOf(int $entryId): array
    {
        $activityId = $this->entry($entryId)[EntryTable::ACTIVITY_ID];
        self::assertIsNumeric($activityId, 'The mail is linked to an activity.');
        $connection = $this->resourceConnection()->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(self::ACTIVITY_TABLE), [
                    'channel',
                    'action',
                    'outcome',
                    'message',
                    'actor_type',
                    'actor_name',
                    'store_id',
                    'occurred_at_ms',
                    'correlation_id',
                ])
                ->where('entity_id = ?', (int) $activityId)
        );
        self::assertIsArray($row);

        return $this->rows([$row])[0];
    }

    /**
     * @param list<int> $entryIds
     * @return list<Row>
     */
    private function addressRowsOf(array $entryIds): array
    {
        $connection = $this->resourceConnection()->getConnection();

        return $this->rows($connection->fetchAll(
            $connection->select()
                ->from($this->resourceConnection()->getTableName(EntryTable::ADDRESS_TABLE))
                ->where(EntryTable::ADDRESS_ENTRY_ID . ' IN (?)', $entryIds)
                ->order(EntryTable::ADDRESS_ID . ' ASC')
        ));
    }

    /**
     * Everything an upgrade could change: the mails, their addresses, the journal and the module's settings
     *
     * @param list<int> $entryIds
     * @return array<string, mixed>
     */
    private function snapshot(array $entryIds): array
    {
        $connection = $this->resourceConnection()->getConnection();

        return [
            'entries' => array_map($this->entry(...), $entryIds),
            'addresses' => $this->addressRowsOf($entryIds),
            'activities' => $connection->fetchOne(
                $connection->select()->from(
                    $this->resourceConnection()->getTableName(self::ACTIVITY_TABLE),
                    ['COUNT(*)']
                )
            ),
            'settings' => $this->storedPaths('email_logger/%'),
        ];
    }

    /**
     * @param array<mixed> $rows
     * @return list<Row>
     */
    private function rows(array $rows): array
    {
        $typed = [];
        foreach ($rows as $row) {
            self::assertIsArray($row);
            $typed[] = array_combine(array_map('strval', array_keys($row)), array_values($row));
        }

        return $typed;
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
     * The mails the test stored
     *
     * @return list<int>
     */
    private function entryIds(): array
    {
        return $this->entryIds ?? self::fail('The stored mails are reset before each test.');
    }
}
