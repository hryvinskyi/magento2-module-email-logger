<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Setup\Patch\Data;

use Hryvinskyi\EmailLogger\Model\Migration\JournalBackfill;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\NonTransactionableInterface;

/**
 * Every mail logged before the journal gets its activity, its addresses one by one and its content decoded
 *
 * A mail the journal does not take now, because it is switched off, keeps waiting; the scheduled job journals it once
 * the journal is switched on. The upgrade does not wrap the patch in a transaction: each mail is completed in a
 * transaction of its own, so a mail the scheduled job linked first, while both run, is rolled back alone and the
 * upgrade goes on with the next one.
 */
class JournalExistingEntries implements DataPatchInterface, NonTransactionableInterface
{
    /**
     * @param JournalBackfill $backfill
     */
    public function __construct(private readonly JournalBackfill $backfill)
    {
    }

    /**
     * Complete the existing mails
     *
     * @return $this
     */
    public function apply(): self
    {
        $this->backfill->run();

        return $this;
    }

    /**
     * The settings are moved first
     *
     * @return list<class-string<DataPatchInterface>>
     */
    public static function getDependencies(): array
    {
        return [MoveSettingsToOwnSection::class];
    }

    /**
     * No other names
     *
     * @return list<string>
     */
    public function getAliases(): array
    {
        return [];
    }
}
