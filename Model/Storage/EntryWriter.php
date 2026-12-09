<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;

/**
 * Stores logged mails with their addresses and files
 *
 * A write that touches more than one table is atomic. When no transaction is open the writer begins its own and rolls
 * it back on failure. When the caller already holds one, the writer neither begins nor rolls back: mail is often sent
 * inside the caller's transaction, and rolling back a nested level would only mark the caller's transaction as rolled
 * back, so the caller's own commit would then fail. The caller's transaction owns atomicity, and the failure is thrown
 * to the caller as it is.
 */
class EntryWriter
{
    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(private readonly ResourceConnection $resourceConnection)
    {
    }

    /**
     * Store a mail with its addresses and files
     *
     * @param NewEntry $entry
     * @param int|null $activityId The activity the mail is journaled as, or null when the journal recorded none
     * @param string|null $correlationId The operation the mail was sent in
     * @return int The id of the stored mail
     * @throws \Throwable When any table refuses the write; nothing of the mail is stored then
     */
    public function add(NewEntry $entry, ?int $activityId, ?string $correlationId): int
    {
        return $this->atomically(function (AdapterInterface $connection) use (
            $entry,
            $activityId,
            $correlationId
        ): int {
            $table = $this->resourceConnection->getTableName(EntryTable::TABLE);
            $connection->insert($table, [
                EntryTable::ACTIVITY_ID => $activityId,
                EntryTable::CORRELATION_ID => $correlationId,
                EntryTable::SENDER => $entry->sender,
                EntryTable::RECIPIENTS => $entry->recipients,
                EntryTable::CC => $entry->cc,
                EntryTable::BCC => $entry->bcc,
                EntryTable::SUBJECT => $entry->subject,
                EntryTable::CONTENT => $entry->content,
                EntryTable::CONTENT_TYPE => $entry->contentType?->value,
                EntryTable::STORE_ID => $entry->storeId,
                EntryTable::STATUS => $entry->status->value,
                EntryTable::STATUS_MESSAGE => $entry->statusMessage,
                EntryTable::SENT_AT => $entry->sentAt,
                EntryTable::RESENT_FROM_ID => $entry->resentFromEntryId,
            ]);
            $entryId = $this->insertedId($connection, $table);
            $this->insertAddresses($connection, $entryId, $entry->addresses);
            $this->insertAttachments($connection, $entryId, $entry->attachments);

            return $entryId;
        });
    }

    /**
     * The id the last insert into the table was given
     *
     * @param AdapterInterface $connection
     * @param string $table
     * @return int
     * @throws \UnexpectedValueException When the connection cannot tell the id
     */
    private function insertedId(AdapterInterface $connection, string $table): int
    {
        $id = $connection instanceof Mysql ? $connection->lastInsertId($table) : null;
        if (!is_numeric($id)) {
            throw new \UnexpectedValueException('The id of the logged email could not be read after storing it.');
        }

        return (int) $id;
    }

    /**
     * Replace the stored addresses of a mail
     *
     * @param int $entryId
     * @param list<EmailAddressInterface> $addresses
     * @return void
     * @throws \Throwable When the address table refuses the write; the old addresses are kept then
     */
    public function replaceAddresses(int $entryId, array $addresses): void
    {
        $this->atomically(function (AdapterInterface $connection) use ($entryId, $addresses): int {
            $connection->delete(
                $this->resourceConnection->getTableName(EntryTable::ADDRESS_TABLE),
                [EntryTable::ADDRESS_ENTRY_ID . ' = ?' => $entryId]
            );
            $this->insertAddresses($connection, $entryId, $addresses);

            return $entryId;
        });
    }

    /**
     * Replace the saved content of a mail; null for both removes it
     *
     * @param int $entryId
     * @param string|null $content
     * @param BodyType|null $type
     * @return void
     * @throws \InvalidArgumentException When the content and its type are not both set or both null
     */
    public function setContent(int $entryId, ?string $content, ?BodyType $type): void
    {
        if (($content === null) !== ($type === null)) {
            throw new \InvalidArgumentException('A mail\'s content is stored with its content type or not at all.');
        }

        $this->connection()->update(
            $this->resourceConnection->getTableName(EntryTable::TABLE),
            [EntryTable::CONTENT => $content, EntryTable::CONTENT_TYPE => $type?->value],
            [EntryTable::ID . ' = ?' => $entryId]
        );
    }

    /**
     * Insert address rows of a mail; a display name longer than its column is cut so it cannot fail the write
     *
     * @param AdapterInterface $connection
     * @param int $entryId
     * @param list<EmailAddressInterface> $addresses
     * @return void
     */
    private function insertAddresses(AdapterInterface $connection, int $entryId, array $addresses): void
    {
        if ($addresses === []) {
            return;
        }

        $connection->insertMultiple(
            $this->resourceConnection->getTableName(EntryTable::ADDRESS_TABLE),
            array_map(
                static fn (EmailAddressInterface $address): array => [
                    EntryTable::ADDRESS_ENTRY_ID => $entryId,
                    EntryTable::ADDRESS_ROLE => $address->getRole()->value,
                    EntryTable::ADDRESS_EMAIL => $address->getEmail(),
                    EntryTable::ADDRESS_NAME => $address->getName() === null
                        ? null
                        : mb_substr($address->getName(), 0, EntryTable::ADDRESS_NAME_MAX_LENGTH),
                ],
                $addresses
            )
        );
    }

    /**
     * Insert the file rows of a mail, one statement per file
     *
     * Several files in one statement could add up past the database server's packet size, which closes the
     * connection; each file on its own was already held to that size. A name, type or Content-ID longer than its
     * column is cut so it cannot fail the write.
     *
     * @param AdapterInterface $connection
     * @param int $entryId
     * @param list<NewAttachment> $attachments
     * @return void
     */
    private function insertAttachments(AdapterInterface $connection, int $entryId, array $attachments): void
    {
        $table = $this->resourceConnection->getTableName(EntryTable::ATTACHMENT_TABLE);
        foreach ($attachments as $attachment) {
            $connection->insert($table, [
                EntryTable::ATTACHMENT_ENTRY_ID => $entryId,
                EntryTable::ATTACHMENT_FILE_NAME => mb_substr(
                    $attachment->fileName,
                    0,
                    EntryTable::ATTACHMENT_FILE_NAME_MAX_LENGTH
                ),
                EntryTable::ATTACHMENT_CONTENT_TYPE => mb_substr(
                    $attachment->contentType,
                    0,
                    EntryTable::ATTACHMENT_CONTENT_TYPE_MAX_LENGTH
                ),
                EntryTable::ATTACHMENT_DISPOSITION => $attachment->disposition->value,
                EntryTable::ATTACHMENT_CONTENT_ID => $attachment->contentId === null
                    ? null
                    : mb_substr($attachment->contentId, 0, EntryTable::ATTACHMENT_CONTENT_ID_MAX_LENGTH),
                EntryTable::ATTACHMENT_SIZE => $attachment->size,
                EntryTable::ATTACHMENT_CONTENT => $attachment->content,
            ]);
        }
    }

    /**
     * Run a write that touches more than one table as one, in a transaction of its own only when none is open
     *
     * @param callable(AdapterInterface):int $write
     * @return int What the write returns
     * @throws \Throwable What the write throws
     */
    private function atomically(callable $write): int
    {
        $connection = $this->connection();
        if ($connection->getTransactionLevel() > 0) {
            return $write($connection);
        }

        $connection->beginTransaction();
        try {
            $result = $write($connection);
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return $result;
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
