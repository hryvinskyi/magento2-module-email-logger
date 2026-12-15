<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Migration;

use Hryvinskyi\ActivityLog\Api\Data\ActivityInterface;
use Hryvinskyi\ActivityLog\Api\Data\ActivityInterfaceFactory;
use Hryvinskyi\ActivityLog\Api\Data\ActorInterface;
use Hryvinskyi\ActivityLog\Api\Data\ActorInterfaceFactory;
use Hryvinskyi\ActivityLog\Api\Data\OriginInterface;
use Hryvinskyi\ActivityLog\Api\Data\OriginInterfaceFactory;
use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\ActivityLog\Model\Data\Activity;
use Hryvinskyi\ActivityLog\Model\Data\Actor;
use Hryvinskyi\ActivityLog\Model\Data\Origin;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Journal\EmailActivityTerms;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyActivity;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntry;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A mail logged before the journal is journaled at the time it was sent; a stored time that names no instant of the
 * calendar is replaced by the clock's instant, never by the process's own reading of the time
 */
class LegacyActivityTest extends TestCase
{
    private const CLOCK_MS = 1767261600000;

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableTimes(): array
    {
        return [
            'a zero date, the time a database keeps when it was given none it could store' => ['0000-00-00 00:00:00'],
            'text in another form than a date and a time of day' => ['yesterday'],
        ];
    }

    /**
     * @dataProvider unreadableTimes
     */
    #[DataProvider('unreadableTimes')]
    public function testAMailWhoseTimeCannotBeReadIsJournaledAtTheClocksInstant(string $sentAt): void
    {
        $activity = $this->legacyActivity()->of($this->entrySentAt($sentAt), 'c0ffee00c0ffee00');

        self::assertSame(self::CLOCK_MS, $activity->getOccurredAtMs());
    }

    /**
     * A mail logged before the journal, sent at the given time
     *
     * @param string $sentAt
     * @return LegacyEntry
     */
    private function entrySentAt(string $sentAt): LegacyEntry
    {
        return new LegacyEntry(
            id: 7,
            sender: 'Store <store@example.com>',
            recipients: '<jane@example.com>',
            cc: '',
            bcc: '',
            subject: 'Your order #100',
            content: null,
            contentDecoded: false,
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: $sentAt,
            hasAddresses: false
        );
    }

    /**
     * @return LegacyActivity
     */
    private function legacyActivity(): LegacyActivity
    {
        $activities = $this->createStub(ActivityInterfaceFactory::class);
        $activities->method('create')->willReturnCallback(
            static fn (array $data): ActivityInterface
                => (new \ReflectionClass(Activity::class))->newInstanceArgs($data)
        );
        $actors = $this->createStub(ActorInterfaceFactory::class);
        $actors->method('create')->willReturnCallback(
            static fn (array $data): ActorInterface => (new \ReflectionClass(Actor::class))->newInstanceArgs($data)
        );
        $origins = $this->createStub(OriginInterfaceFactory::class);
        $origins->method('create')->willReturnCallback(
            static fn (array $data): OriginInterface => (new \ReflectionClass(Origin::class))->newInstanceArgs($data)
        );
        $clock = $this->createStub(MillisecondClockInterface::class);
        $clock->method('nowMs')->willReturn(self::CLOCK_MS);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([]);

        return new LegacyActivity(new EmailActivityTerms(), $activities, $actors, $origins, $storeManager, $clock);
    }
}
