<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Reads the logged mails that wait for their activity, and claims each one for the activity a run recorded for it
 *
 * Only mails logged before the journal can wait: a mail logged since is stored only once the journal has taken it. A
 * claim links the mail only while it is still unlinked, in the same statement that checks it, so of two runs that
 * read the same mail, the one that links it second learns it lost and keeps no activity of its own for it.
 */
class LegacyEntrySource
{
    private const string ALIAS = 'entry';
    private const string HAS_ADDRESSES = 'has_addresses';

    /**
     * @param ResourceConnection $resourceConnection
     * @param LegacyEntryFactory $entryFactory
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly LegacyEntryFactory $entryFactory
    ) {
    }

    /**
     * The next waiting mails, in the order they were logged
     *
     * @param int $afterId Only mails logged after this one
     * @param int $limit At most this many
     * @return list<LegacyEntry>
     */
    public function following(int $afterId, int $limit): array
    {
        $connection = $this->resourceConnection->getConnection();
        $alias = self::ALIAS;
        $addressTable = $connection->quoteIdentifier(
            $this->resourceConnection->getTableName(EntryTable::ADDRESS_TABLE)
        );
        $select = $connection->select()
            ->from(
                [$alias => $this->resourceConnection->getTableName(EntryTable::TABLE)],
                [
                    EntryTable::ID,
                    EntryTable::SENDER,
                    EntryTable::RECIPIENTS,
                    EntryTable::CC,
                    EntryTable::BCC,
                    EntryTable::SUBJECT,
                    EntryTable::CONTENT,
                    EntryTable::CONTENT_TYPE,
                    EntryTable::STORE_ID,
                    EntryTable::STATUS,
                    EntryTable::STATUS_MESSAGE,
                    EntryTable::SENT_AT,
                    self::HAS_ADDRESSES => sprintf(
                        '(EXISTS (SELECT 1 FROM %1$s WHERE %1$s.%2$s = %3$s.%4$s))',
                        $addressTable,
                        EntryTable::ADDRESS_ENTRY_ID,
                        $alias,
                        EntryTable::ID
                    ),
                ]
            )
            ->where(sprintf('%s.%s > ?', $alias, EntryTable::ID), $afterId)
            ->where(sprintf('%s.%s IS NULL', $alias, EntryTable::ACTIVITY_ID))
            ->order(sprintf('%s.%s %s', $alias, EntryTable::ID, Select::SQL_ASC))
            ->limit($limit);

        $entries = [];
        foreach ($connection->fetchAll($select) as $row) {
            if (is_array($row)) {
                $entries[] = $this->entry($row);
            }
        }

        return $entries;
    }

    /**
     * Link a waiting mail to the activity recorded for it, unless another run linked it first
     *
     * @param int $entryId
     * @param int $activityId
     * @param string $correlationId
     * @return bool Whether this call linked it; false when the mail was linked already
     */
    public function claim(int $entryId, int $activityId, string $correlationId): bool
    {
        return $this->resourceConnection->getConnection()->update(
            $this->resourceConnection->getTableName(EntryTable::TABLE),
            [EntryTable::ACTIVITY_ID => $activityId, EntryTable::CORRELATION_ID => $correlationId],
            [EntryTable::ID . ' = ?' => $entryId, EntryTable::ACTIVITY_ID . ' IS NULL']
        ) === 1;
    }

    /**
     * The waiting mail a stored row holds
     *
     * @param array<mixed> $row
     * @return LegacyEntry
     */
    private function entry(array $row): LegacyEntry
    {
        $content = $row[EntryTable::CONTENT] ?? null;
        $storeId = $row[EntryTable::STORE_ID] ?? null;
        $statusMessage = $row[EntryTable::STATUS_MESSAGE] ?? null;

        return $this->entryFactory->create([
            'id' => $this->int($row[EntryTable::ID] ?? null),
            'sender' => $this->text($row[EntryTable::SENDER] ?? null),
            'recipients' => $this->text($row[EntryTable::RECIPIENTS] ?? null),
            'cc' => $this->text($row[EntryTable::CC] ?? null),
            'bcc' => $this->text($row[EntryTable::BCC] ?? null),
            'subject' => $this->text($row[EntryTable::SUBJECT] ?? null),
            'content' => is_string($content) ? $content : null,
            'contentDecoded' => ($row[EntryTable::CONTENT_TYPE] ?? null) !== null,
            'storeId' => is_numeric($storeId) ? (int) $storeId : null,
            'status' => EmailStatus::from($this->text($row[EntryTable::STATUS] ?? null)),
            'statusMessage' => is_scalar($statusMessage) ? (string) $statusMessage : null,
            'sentAt' => $this->text($row[EntryTable::SENT_AT] ?? null),
            'hasAddresses' => (bool) $this->int($row[self::HAS_ADDRESSES] ?? null),
        ]);
    }

    /**
     * A stored number, or 0
     *
     * @param mixed $value
     * @return int
     */
    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * A stored value as text, or an empty string
     *
     * @param mixed $value
     * @return string
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
