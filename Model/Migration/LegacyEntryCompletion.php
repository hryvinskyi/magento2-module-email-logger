<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\ActivityLog\Api\ActivityRecorderInterface;
use Hryvinskyi\EmailLogger\Model\Storage\EntryWriter;
use Magento\Framework\App\ResourceConnection;

/**
 * Completes one mail that waits for its activity: the activity, the addresses one by one and the content decoded
 *
 * The mail is linked to its activity when the journal records one; while the journal records none, the mail keeps
 * waiting and still gets its addresses and its decoded content. Everything one mail gets is written in one
 * transaction, so a run stopped between the activity and the link leaves neither. When another run linked the mail
 * since it was read, the transaction is rolled back: the activity recorded for it is not kept, and the other run
 * wrote the rest.
 *
 * That transaction is the outermost one: inside a transaction someone else opened, a rollback would only mark the outer
 * one as rolled back and break whatever runs in it next, so a completion inside one is refused before anything is
 * recorded.
 */
class LegacyEntryCompletion
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param LegacyEntrySource $entries
     * @param LegacyActivity $legacyActivity
     * @param ActivityRecorderInterface $activityRecorder
     * @param LegacyAddressParser $addressParser
     * @param LegacyContent $legacyContent
     * @param EntryWriter $entryWriter
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly LegacyEntrySource $entries,
        private readonly LegacyActivity $legacyActivity,
        private readonly ActivityRecorderInterface $activityRecorder,
        private readonly LegacyAddressParser $addressParser,
        private readonly LegacyContent $legacyContent,
        private readonly EntryWriter $entryWriter
    ) {
    }

    /**
     * Complete the mail in a transaction of its own
     *
     * @param LegacyEntry $entry
     * @return bool Whether it was journaled by this call
     * @throws \LogicException When it is called inside a transaction already open; nothing is written then
     * @throws \Throwable When a write fails; nothing of the mail is written then
     */
    public function complete(LegacyEntry $entry): bool
    {
        $connection = $this->resourceConnection->getConnection();
        if ($connection->getTransactionLevel() > 0) {
            throw new \LogicException(
                'A logged mail is completed in a transaction of its own; it cannot be completed inside another one.'
            );
        }
        $connection->beginTransaction();
        try {
            $correlationId = bin2hex(random_bytes(8));
            $activityId = $this->activityRecorder->record($this->legacyActivity->of($entry, $correlationId));
            $claimed = $activityId === null || $this->entries->claim($entry->id, $activityId, $correlationId);
            if ($claimed) {
                $this->completeDetails($entry);
            }
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        if (!$claimed) {
            $connection->rollBack();

            return false;
        }
        $connection->commit();

        return $activityId !== null;
    }

    /**
     * Store the addresses and the decoded content the mail still misses
     *
     * @param LegacyEntry $entry
     * @return void
     */
    private function completeDetails(LegacyEntry $entry): void
    {
        $addresses = $entry->hasAddresses ? [] : $this->addressParser->addressesOf($entry);
        if ($addresses !== []) {
            $this->entryWriter->replaceAddresses($entry->id, $addresses);
        }

        if ($entry->content !== null && !$entry->contentDecoded) {
            $decoded = $this->legacyContent->decode($entry->content);
            $this->entryWriter->setContent($entry->id, $decoded?->getContent(), $decoded?->getType());
        }
    }
}
