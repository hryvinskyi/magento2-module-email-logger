<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model\Migration;

use Hryvinskyi\ActivityLog\Model\Config as ActivityLogConfig;
use Hryvinskyi\EmailLogger\Model\Migration\JournalBackfill;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntryCompletion;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntrySource;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\LegacyMails;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * A mail is journaled once: a backfill stopped between a mail's activity and the link to it keeps neither, so the
 * next run journals the mail once; and a run that finds a mail already linked by another run since it read the mail
 * keeps no activity of its own for it
 *
 * The first run is stopped by a link that fails for the test's mail; every other mail is linked for real. The second
 * reads the test's mail as it was before another run linked it. Neither runs inside a test transaction: the backfill
 * completes each mail in a transaction of its own and refuses to run inside another one, as an upgrade and the cron
 * run it. The first run reads every mail that still waits for the backfill, so mails other runs left are completed
 * before it reaches the test's own. The test's mail, and any activity named after its subject, are removed when the
 * test ends.
 */
#[DbIsolation(false)]
class JournalBackfillAtomicityTest extends TestCase
{
    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var LegacyMails|null
     */
    private ?LegacyMails $mails = null;

    /**
     * @var string|null
     */
    private ?string $subject = null;

    protected function setUp(): void
    {
        $mails = Bootstrap::getObjectManager()->create(LegacyMails::class);
        self::assertInstanceOf(LegacyMails::class, $mails);
        $this->mails = $mails;
        $this->subject = '';
        self::service(ReinitableConfigInterface::class)->setValue(ActivityLogConfig::XML_PATH_ENABLED, '1');
    }

    protected function tearDown(): void
    {
        $this->mails()->remove($this->subject() === '' ? [] : [$this->subject()]);
        self::service(ReinitableConfigInterface::class)->reinit();
    }

    public function testAMailWhoseLinkFailsKeepsNoActivityAndStaysUnlinked(): void
    {
        $this->subject = 'Backfill atomicity ' . bin2hex(random_bytes(4));
        $entryId = $this->mails()->insert($this->subject());
        $backfill = $this->backfillReading($this->sourceFailingToLink($entryId));

        try {
            $backfill->run();
            self::fail('The failing link should stop the run.');
        } catch (\RuntimeException $exception) {
            self::assertSame('The process stops here.', $exception->getMessage());
        }

        self::assertSame(
            0,
            $this->mails()->activitiesNamed($this->subject()),
            'The activity of the stopped mail is rolled back.'
        );
        self::assertNull(
            $this->mails()->activityIdOf($entryId),
            'The mail stays unlinked, so the next run journals it.'
        );
        self::assertSame(0, self::service(ResourceConnection::class)->getConnection()->getTransactionLevel());
    }

    public function testAMailAnotherRunLinkedSinceThisRunReadItKeepsOnlyTheOtherRunsActivity(): void
    {
        $this->subject = 'Backfill claim ' . bin2hex(random_bytes(4));
        $entryId = $this->mails()->insert($this->subject());
        $stale = $this->mails()->asRead($entryId, $this->subject());
        $otherRunsActivity = $this->mails()->linkedByAnotherRun($stale);
        $real = self::service(LegacyEntrySource::class);
        $source = $this->createStub(LegacyEntrySource::class);
        $source->method('following')->willReturnCallback(
            static fn (int $afterId): array => $afterId < $stale->id ? [$stale] : []
        );
        $source->method('claim')->willReturnCallback($real->claim(...));

        self::assertSame(0, $this->backfillReading($source)->run(), 'The run journals nothing.');

        self::assertSame(
            1,
            $this->mails()->activitiesNamed($this->subject()),
            'Only the other run\'s activity is kept.'
        );
        self::assertSame($otherRunsActivity, $this->mails()->activityIdOf($entryId));
        self::assertSame(0, self::service(ResourceConnection::class)->getConnection()->getTransactionLevel());
    }

    /**
     * A backfill over the given source, with every other collaborator real
     *
     * @param LegacyEntrySource $source
     * @return JournalBackfill
     */
    private function backfillReading(LegacyEntrySource $source): JournalBackfill
    {
        $objects = Bootstrap::getObjectManager();
        $backfill = $objects->create(JournalBackfill::class, [
            'entries' => $source,
            'completion' => $objects->create(
                LegacyEntryCompletion::class,
                ['entries' => $source]
            ),
        ]);
        self::assertInstanceOf(JournalBackfill::class, $backfill);

        return $backfill;
    }

    /**
     * A source whose link fails for the given mail and that reads and links every other mail for real
     *
     * @param int $entryId
     * @return LegacyEntrySource
     */
    private function sourceFailingToLink(int $entryId): LegacyEntrySource
    {
        $real = self::service(LegacyEntrySource::class);
        $source = $this->createStub(LegacyEntrySource::class);
        $source->method('following')->willReturnCallback($real->following(...));
        $source->method('claim')->willReturnCallback(
            static function (int $id, int $activityId, string $correlationId) use ($entryId, $real): bool {
                if ($id === $entryId) {
                    throw new \RuntimeException('The process stops here.');
                }

                return $real->claim($id, $activityId, $correlationId);
            }
        );

        return $source;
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
     * @return LegacyMails
     */
    private function mails(): LegacyMails
    {
        return $this->mails ?? self::fail('The mails are set before each test.');
    }

    /**
     * The subject of the mail the test stored, empty until it stores one
     *
     * @return string
     */
    private function subject(): string
    {
        return $this->subject ?? self::fail('The subject is reset before each test.');
    }
}
