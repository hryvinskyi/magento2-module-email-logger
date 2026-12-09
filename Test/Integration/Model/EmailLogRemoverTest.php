<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model;

use Hryvinskyi\ActivityLog\Api\ActivityRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogRemoverInterface;
use Hryvinskyi\EmailLogger\Model\EmailLogRemover;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailLogger\Model\Storage\JournalLinks;
use Magento\Framework\App\ResourceConnection;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Removing logged mails removes the activities they are journaled as, so the journal and the log never disagree
 *
 * That holds when another process links a mail to a new activity after the removal read it as unjournaled: the mail
 * goes, and its new activity with it.
 */
#[DbIsolation(true)]
class EmailLogRemoverTest extends TestCase
{
    /**
     * @var EmailEntries
     */
    private EmailEntries $entries;

    /**
     * @var EmailLogRemoverInterface
     */
    private EmailLogRemoverInterface $remover;

    /**
     * @var EmailLogEntryRepositoryInterface
     */
    private EmailLogEntryRepositoryInterface $repository;

    /**
     * @var ActivityRepositoryInterface
     */
    private ActivityRepositoryInterface $activities;

    protected function setUp(): void
    {
        $this->entries = $this->created(EmailEntries::class);
        $this->remover = $this->service(EmailLogRemoverInterface::class);
        $this->repository = $this->service(EmailLogEntryRepositoryInterface::class);
        $this->activities = $this->service(ActivityRepositoryInterface::class);
    }

    public function testRemovingJournaledEntriesRemovesTheirActivitiesAndNothingElse(): void
    {
        [$first, $firstActivity] = $this->entries->journaled($this->entries->mail());
        [$second, $secondActivity] = $this->entries->journaled($this->entries->mail());
        [$kept, $keptActivity] = $this->entries->journaled($this->entries->mail());

        self::assertSame(2, $this->remover->remove([$first, $second]));

        self::assertFalse($this->entryExists($first));
        self::assertFalse($this->entryExists($second));
        self::assertFalse($this->activityExists($firstActivity));
        self::assertFalse($this->activityExists($secondActivity));
        self::assertTrue($this->entryExists($kept));
        self::assertTrue($this->activityExists($keptActivity));
    }

    public function testAnEntryWithoutAnActivityIsRemovedAlone(): void
    {
        $unjournaled = $this->entries->unjournaled($this->entries->mail());
        [$kept, $keptActivity] = $this->entries->journaled($this->entries->mail());

        self::assertSame(1, $this->remover->remove([$unjournaled]));

        self::assertFalse($this->entryExists($unjournaled));
        self::assertTrue($this->entryExists($kept));
        self::assertTrue($this->activityExists($keptActivity));
    }

    public function testAnEntryLinkedAfterItWasReadAsUnjournaledIsRemovedWithItsNewActivity(): void
    {
        $entryId = $this->entries->unjournaled($this->entries->mail());
        $linkedMeanwhile = null;
        $real = $this->service(JournalLinks::class);
        $links = $this->createStub(JournalLinks::class);
        $links->method('of')->willReturnCallback(
            function (array $entryIds) use ($real, $entryId, &$linkedMeanwhile): array {
                $read = $real->of(array_values(array_filter($entryIds, is_int(...))));
                if ($linkedMeanwhile === null) {
                    [$linkedMeanwhile, $correlationId] = $this->entries->activity();
                    $resource = $this->service(ResourceConnection::class);
                    $resource->getConnection()->update(
                        $resource->getTableName(EntryTable::TABLE),
                        [EntryTable::ACTIVITY_ID => $linkedMeanwhile, EntryTable::CORRELATION_ID => $correlationId],
                        [EntryTable::ID . ' = ?' => $entryId]
                    );
                }

                return $read;
            }
        );
        $remover = Bootstrap::getObjectManager()->create(EmailLogRemover::class, ['links' => $links]);
        self::assertInstanceOf(EmailLogRemover::class, $remover);

        self::assertSame(1, $remover->remove([$entryId]), 'The mail is counted once.');

        self::assertIsInt($linkedMeanwhile);
        self::assertFalse($this->entryExists($entryId));
        self::assertFalse($this->activityExists($linkedMeanwhile), 'The activity linked meanwhile goes with the mail.');
    }

    public function testUnknownIdsRemoveNothing(): void
    {
        self::assertSame(0, $this->remover->remove([2000000000]));
    }

    /**
     * @param int $entryId
     * @return bool
     */
    private function entryExists(int $entryId): bool
    {
        try {
            $this->repository->get($entryId);

            return true;
        } catch (NoSuchEntityException) {
            return false;
        }
    }

    /**
     * @param int $activityId
     * @return bool
     */
    private function activityExists(int $activityId): bool
    {
        try {
            $this->activities->get($activityId);

            return true;
        } catch (NoSuchEntityException) {
            return false;
        }
    }

    /**
     * A new object from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function created(string $type): object
    {
        $object = Bootstrap::getObjectManager()->create($type);
        self::assertInstanceOf($type, $object);

        return $object;
    }

    /**
     * A service from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function service(string $type): object
    {
        $service = Bootstrap::getObjectManager()->get($type);
        self::assertInstanceOf($type, $service);

        return $service;
    }
}
