<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Setup\Patch\Data;

use Hryvinskyi\ActivityLog\Model\Config as ActivityLogConfig;
use Hryvinskyi\EmailLogger\Model\Migration\JournalBackfill;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntry;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntryCompletion;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntrySource;
use Hryvinskyi\EmailLogger\Setup\Patch\Data\JournalExistingEntries;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\LegacyMails;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\PatchApplier;
use Magento\Framework\Setup\Patch\PatchHistory;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * The upgrade journals the mails logged before the journal while the scheduled job does the same: a mail the job
 * linked first keeps only the job's activity, the upgrade goes on with the next mail, and it completes
 *
 * The patch is applied the way the upgrade applies it, by the module's data patches, after it is taken out of the
 * applied patches. The upgrade reads the first test mail as it was before the job linked it; every other mail it reads
 * and links for real. Nothing runs inside a test transaction, as the upgrade does not; the test's mails and their
 * activities are removed when the test ends, and the patch is recorded as applied again.
 */
#[DbIsolation(false)]
class JournalExistingEntriesTest extends TestCase
{
    private const MODULE = 'Hryvinskyi_EmailLogger';

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var list<string>|null
     */
    private ?array $subjects = null;

    /**
     * @var LegacyMails|null
     */
    private ?LegacyMails $mails = null;

    protected function setUp(): void
    {
        $mails = self::objects()->create(LegacyMails::class);
        self::assertInstanceOf(LegacyMails::class, $mails);
        $this->mails = $mails;
        $this->subjects = [];
        self::service(ReinitableConfigInterface::class)->setValue(ActivityLogConfig::XML_PATH_ENABLED, '1');
    }

    protected function tearDown(): void
    {
        $this->mails()->remove($this->subjects());
        self::objects()->removeSharedInstance(JournalBackfill::class);
        self::objects()->removeSharedInstance(PatchHistory::class);
        $history = self::objects()->create(PatchHistory::class);
        self::assertInstanceOf(PatchHistory::class, $history);
        if (!$history->isApplied(JournalExistingEntries::class)) {
            $history->fixPatch(JournalExistingEntries::class);
        }
        self::service(ReinitableConfigInterface::class)->reinit();
    }

    public function testTheUpgradeCompletesWhenTheJobLinkedAMailFirst(): void
    {
        $this->subjects = ['Upgrade race ' . bin2hex(random_bytes(4)), 'Upgrade next ' . bin2hex(random_bytes(4))];
        $linkedByTheJob = $this->mails()->insert($this->subjects()[0]);
        $next = $this->mails()->insert($this->subjects()[1]);
        $stale = $this->mails()->asRead($linkedByTheJob, $this->subjects()[0]);
        $jobsActivity = $this->mails()->linkedByAnotherRun($stale);

        $this->applyThePatchReading($this->sourceReadingBeforeTheJob($stale));

        self::assertSame(1, $this->mails()->activitiesNamed($this->subjects()[0]), 'Only the job\'s activity is kept.');
        self::assertSame($jobsActivity, $this->mails()->activityIdOf($linkedByTheJob));
        self::assertSame(1, $this->mails()->activitiesNamed($this->subjects()[1]), 'The next mail is journaled.');
        self::assertNotNull($this->mails()->activityIdOf($next));
        self::assertSame(0, self::service(ResourceConnection::class)->getConnection()->getTransactionLevel());
    }

    /**
     * Apply the module's data patches the way the upgrade does, with the backfill reading the given source
     *
     * @param LegacyEntrySource $source
     * @return void
     */
    private function applyThePatchReading(LegacyEntrySource $source): void
    {
        $objects = self::objects();
        $resource = self::service(ResourceConnection::class);
        $resource->getConnection()->delete(
            $resource->getTableName(PatchHistory::TABLE_NAME),
            [PatchHistory::CLASS_NAME . ' = ?' => JournalExistingEntries::class]
        );
        $objects->addSharedInstance($objects->create(PatchHistory::class), PatchHistory::class);
        $objects->addSharedInstance(
            $objects->create(JournalBackfill::class, [
                'entries' => $source,
                'completion' => $objects->create(LegacyEntryCompletion::class, ['entries' => $source]),
            ]),
            JournalBackfill::class
        );

        $applier = $objects->create(PatchApplier::class);
        self::assertInstanceOf(PatchApplier::class, $applier);
        $applier->applyDataPatch(self::MODULE);
    }

    /**
     * A source that reads the given mail as it was before the job linked it, and every other mail and link for real
     *
     * @param LegacyEntry $stale
     * @return LegacyEntrySource
     */
    private function sourceReadingBeforeTheJob(LegacyEntry $stale): LegacyEntrySource
    {
        $real = self::service(LegacyEntrySource::class);
        $source = $this->createStub(LegacyEntrySource::class);
        $source->method('following')->willReturnCallback(
            static function (int $afterId, int $limit) use ($real, $stale): array {
                $entries = $real->following($afterId, $limit);
                if ($stale->id > $afterId) {
                    $entries[] = $stale;
                }
                usort($entries, static fn (LegacyEntry $a, LegacyEntry $b): int => $a->id <=> $b->id);

                return array_slice($entries, 0, $limit);
            }
        );
        $source->method('claim')->willReturnCallback($real->claim(...));

        return $source;
    }

    /**
     * @return ObjectManager
     */
    private static function objects(): ObjectManager
    {
        $objects = Bootstrap::getObjectManager();
        self::assertInstanceOf(ObjectManager::class, $objects);

        return $objects;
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
     * The subjects of the mails the test stored
     *
     * @return list<string>
     */
    private function subjects(): array
    {
        return $this->subjects ?? self::fail('The subjects are reset before each test.');
    }

    /**
     * @return LegacyMails
     */
    private function mails(): LegacyMails
    {
        return $this->mails ?? self::fail('The mails are set before each test.');
    }
}
