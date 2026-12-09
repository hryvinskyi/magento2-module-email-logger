<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

/**
 * Journals the logged mails that wait for their activity, completing their addresses and content on the way
 *
 * Mails are read in batches, in the order they were logged, and each is completed on its own. A run can be repeated:
 * a mail it journals stops waiting, and a mail the journal did not take (it was switched off, or failed) waits for a
 * later run, which journals it once. A run may be bounded, so the scheduled one takes a known share of the work and
 * leaves the rest to the next.
 */
class JournalBackfill
{
    /**
     * @param LegacyEntrySource $entries
     * @param LegacyEntryCompletion $completion
     * @param int $batchSize
     */
    public function __construct(
        private readonly LegacyEntrySource $entries,
        private readonly LegacyEntryCompletion $completion,
        private readonly int $batchSize = 100
    ) {
    }

    /**
     * Complete the waiting mails
     *
     * @param int|null $limit The most mails to go through; null for every waiting mail
     * @return int Mails journaled
     */
    public function run(?int $limit = null): int
    {
        $remaining = $limit ?? PHP_INT_MAX;
        $journaled = 0;
        $afterId = 0;
        do {
            $size = min($this->batchSize, $remaining);
            $batch = $size > 0 ? $this->entries->following($afterId, $size) : [];
            foreach ($batch as $entry) {
                $afterId = $entry->id;
                $journaled += $this->completion->complete($entry) ? 1 : 0;
            }
            $remaining -= count($batch);
        } while (count($batch) === $this->batchSize);

        return $journaled;
    }
}
