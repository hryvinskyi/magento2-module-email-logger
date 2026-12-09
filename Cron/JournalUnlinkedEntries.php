<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Cron;

use Hryvinskyi\ActivityLog\Api\ConfigInterface as JournalConfigInterface;
use Hryvinskyi\EmailLogger\Model\Migration\JournalBackfill;

/**
 * Journals the logged mails that still have no activity, as soon as the journal takes activities
 *
 * Mails logged before the journal while it was switched off wait without an activity, and without one the log shows
 * them but cannot open them. While the journal is off the job does nothing; otherwise it runs the backfill over at
 * most the given number of waiting mails, and the next run goes on with the rest.
 */
class JournalUnlinkedEntries
{
    /**
     * @param JournalConfigInterface $journalConfig
     * @param JournalBackfill $backfill
     * @param int $mailsPerRun
     */
    public function __construct(
        private readonly JournalConfigInterface $journalConfig,
        private readonly JournalBackfill $backfill,
        private readonly int $mailsPerRun = 5000
    ) {
    }

    /**
     * Journal the waiting mails while the journal is on
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->journalConfig->isEnabled()) {
            return;
        }

        $this->backfill->run($this->mailsPerRun);
    }
}
