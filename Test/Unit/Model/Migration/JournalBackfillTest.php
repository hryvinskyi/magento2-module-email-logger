<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Migration;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Migration\JournalBackfill;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntry;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntryCompletion;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntrySource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A run reads the mails it completes in batches: without a bound it completes every one of them, however many batches
 * that takes; with a bound it stops once it has gone through that many
 */
class JournalBackfillTest extends TestCase
{
    private const BATCH_SIZE = 2;
    private const WAITING = [3, 5, 8, 13, 21];

    /**
     * @return array<string, array{int|null, list<int>}>
     */
    public static function bounds(): array
    {
        return [
            'no bound: every mail, over as many batches as it takes' => [null, self::WAITING],
            'a bound: the first mails up to it, the last batch cut short' => [3, [3, 5, 8]],
        ];
    }

    /**
     * @dataProvider bounds
     * @param int|null $bound
     * @param list<int> $completed
     */
    #[DataProvider('bounds')]
    public function testARunCompletesTheWaitingMailsUpToItsBound(?int $bound, array $completed): void
    {
        $source = $this->createStub(LegacyEntrySource::class);
        $source->method('following')->willReturnCallback(
            fn (int $afterId, int $limit): array => array_map(
                $this->entry(...),
                array_slice(
                    array_values(array_filter(self::WAITING, static fn (int $id): bool => $id > $afterId)),
                    0,
                    $limit
                )
            )
        );
        $seen = [];
        $completion = $this->createStub(LegacyEntryCompletion::class);
        $completion->method('complete')->willReturnCallback(static function (LegacyEntry $entry) use (&$seen): bool {
            $seen[] = $entry->id;

            return true;
        });

        $journaled = (new JournalBackfill($source, $completion, self::BATCH_SIZE))->run($bound);

        self::assertSame([$completed, count($completed)], [$seen, $journaled]);
    }

    /**
     * A mail waiting for the backfill
     *
     * @param int $id
     * @return LegacyEntry
     */
    private function entry(int $id): LegacyEntry
    {
        return new LegacyEntry(
            id: $id,
            sender: '<store@example.com>',
            recipients: '<jane@example.com>',
            cc: '',
            bcc: '',
            subject: 'Mail ' . $id,
            content: null,
            contentDecoded: false,
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: '2025-01-15 10:00:00',
            hasAddresses: true
        );
    }
}
