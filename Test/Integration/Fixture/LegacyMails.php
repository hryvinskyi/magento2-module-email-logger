<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Fixture;

use Hryvinskyi\ActivityLog\Api\ActivityRecorderInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyActivity;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntry;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;

/**
 * Stores mails the way they were logged before the journal, plays the other run that links one of them first, and
 * reads what the journal holds for them
 *
 * Each mail is told apart by its subject, which the journal takes as the action of the mail's activity.
 */
class LegacyMails
{
    private const string ACTIVITY_TABLE = 'hryvinskyi_activity_log';
    private const string SENDER = 'Store <store@example.com>';
    private const string RECIPIENTS = '<jane@example.com>';
    private const string SENT_AT = '2025-01-15 10:00:00';

    /**
     * @param ResourceConnection $resourceConnection
     * @param ActivityRecorderInterface $activityRecorder
     * @param LegacyActivity $legacyActivity
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ActivityRecorderInterface $activityRecorder,
        private readonly LegacyActivity $legacyActivity
    ) {
    }

    /**
     * Store a mail as it was logged before the journal: no activity, no address rows, no content
     *
     * @param string $subject
     * @return int The entry id
     * @throws \RuntimeException When the row gets no id, or the connection cannot tell it
     */
    public function insert(string $subject): int
    {
        $connection = $this->resourceConnection->getConnection();
        if (!$connection instanceof Mysql) {
            throw new \RuntimeException('The legacy mail needs a MySQL connection to learn its id.');
        }
        $table = $this->resourceConnection->getTableName(EntryTable::TABLE);
        $connection->insert($table, [
            EntryTable::SENDER => self::SENDER,
            EntryTable::RECIPIENTS => self::RECIPIENTS,
            EntryTable::SUBJECT => $subject,
            EntryTable::STORE_ID => 1,
            EntryTable::STATUS => EmailStatus::Sent->value,
            EntryTable::SENT_AT => self::SENT_AT,
        ]);
        $id = $connection->lastInsertId($table);
        if (!is_numeric($id)) {
            throw new \RuntimeException('The legacy mail was stored without an id.');
        }

        return (int) $id;
    }

    /**
     * A stored mail as a run reads it while it still waits for its activity
     *
     * @param int $entryId
     * @param string $subject
     * @return LegacyEntry
     */
    public function asRead(int $entryId, string $subject): LegacyEntry
    {
        return new LegacyEntry(
            id: $entryId,
            sender: self::SENDER,
            recipients: self::RECIPIENTS,
            cc: '',
            bcc: '',
            subject: $subject,
            content: null,
            contentDecoded: false,
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: self::SENT_AT,
            hasAddresses: false
        );
    }

    /**
     * Journal a mail the way another run does, and link it to that activity
     *
     * @param LegacyEntry $entry
     * @return int The other run's activity id
     * @throws \RuntimeException When the journal records nothing
     */
    public function linkedByAnotherRun(LegacyEntry $entry): int
    {
        $correlationId = bin2hex(random_bytes(8));
        $activityId = $this->activityRecorder->record($this->legacyActivity->of($entry, $correlationId));
        if ($activityId === null) {
            throw new \RuntimeException('The journal recorded no activity for the other run.');
        }
        $this->resourceConnection->getConnection()->update(
            $this->resourceConnection->getTableName(EntryTable::TABLE),
            [EntryTable::ACTIVITY_ID => $activityId, EntryTable::CORRELATION_ID => $correlationId],
            [EntryTable::ID . ' = ?' => $entry->id]
        );

        return $activityId;
    }

    /**
     * How many activities are named after a subject
     *
     * @param string $subject
     * @return int
     */
    public function activitiesNamed(string $subject): int
    {
        $connection = $this->resourceConnection->getConnection();

        return (int) $connection->fetchOne(
            $connection->select()
                ->from($this->resourceConnection->getTableName(self::ACTIVITY_TABLE), ['COUNT(*)'])
                ->where('action = ?', $subject)
        );
    }

    /**
     * The activity a mail is linked to, or null
     *
     * @param int $entryId
     * @return int|null
     */
    public function activityIdOf(int $entryId): ?int
    {
        $connection = $this->resourceConnection->getConnection();
        $id = $connection->fetchOne(
            $connection->select()
                ->from($this->resourceConnection->getTableName(EntryTable::TABLE), [EntryTable::ACTIVITY_ID])
                ->where(EntryTable::ID . ' = ?', $entryId)
        );

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Remove the mails with the given subjects and every activity named after them
     *
     * @param list<string> $subjects
     * @return void
     */
    public function remove(array $subjects): void
    {
        if ($subjects === []) {
            return;
        }
        $connection = $this->resourceConnection->getConnection();
        $connection->delete(
            $this->resourceConnection->getTableName(EntryTable::TABLE),
            [EntryTable::SUBJECT . ' IN (?)' => $subjects]
        );
        $connection->delete(
            $this->resourceConnection->getTableName(self::ACTIVITY_TABLE),
            ['action IN (?)' => $subjects]
        );
    }
}
