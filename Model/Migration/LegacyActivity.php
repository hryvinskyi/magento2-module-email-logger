<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\ActivityLog\Api\Data\ActivityInterface;
use Hryvinskyi\ActivityLog\Api\Data\ActivityInterfaceFactory;
use Hryvinskyi\ActivityLog\Api\Data\ActorInterfaceFactory;
use Hryvinskyi\ActivityLog\Api\Data\ActorType;
use Hryvinskyi\ActivityLog\Api\Data\OriginInterfaceFactory;
use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\EmailLogger\Model\Journal\EmailActivityTerms;
use Hryvinskyi\EmailLogger\Model\Journal\EmailChannel;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The activity a mail logged before the journal is journaled as
 *
 * It is recorded in the "email" channel, attributed to an unknown sender of the past (the process that runs the
 * backfill sent nothing), at the time the mail was sent, and under its store view only while that store view exists.
 * The time is read as UTC when it is a date of the calendar and a time of day ("Y-m-d H:i:s"); any other stored time,
 * such as the zero date a database keeps when it was given a time it could not store, is replaced by the clock's
 * instant.
 */
class LegacyActivity
{
    public const string UNKNOWN_ACTOR = 'unknown (logged before 2.0)';
    private const string SENT_AT_PATTERN = '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/';

    /**
     * @param EmailActivityTerms $terms
     * @param ActivityInterfaceFactory $activityFactory
     * @param ActorInterfaceFactory $actorFactory
     * @param OriginInterfaceFactory $originFactory
     * @param StoreManagerInterface $storeManager
     * @param MillisecondClockInterface $clock
     */
    public function __construct(
        private readonly EmailActivityTerms $terms,
        private readonly ActivityInterfaceFactory $activityFactory,
        private readonly ActorInterfaceFactory $actorFactory,
        private readonly OriginInterfaceFactory $originFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly MillisecondClockInterface $clock
    ) {
    }

    /**
     * The activity of the mail, in the given operation
     *
     * @param LegacyEntry $entry
     * @param string $correlationId
     * @return ActivityInterface
     */
    public function of(LegacyEntry $entry, string $correlationId): ActivityInterface
    {
        return $this->activityFactory->create([
            'correlationId' => $correlationId,
            'channel' => EmailChannel::CODE,
            'action' => $this->terms->action($entry->subject),
            'actor' => $this->actorFactory->create(['type' => ActorType::Anonymous, 'name' => self::UNKNOWN_ACTOR]),
            'outcome' => $this->terms->outcome($entry->status),
            'origin' => $this->originFactory->create(['storeId' => $this->existingStoreId($entry->storeId)]),
            'occurredAtMs' => $this->sentAtMs($entry->sentAt) ?? $this->clock->nowMs(),
            'message' => $this->terms->message($entry->statusMessage),
        ]);
    }

    /**
     * The mail's store view, or null when it no longer exists
     *
     * @param int|null $storeId
     * @return int|null
     */
    private function existingStoreId(?int $storeId): ?int
    {
        return $storeId !== null && array_key_exists($storeId, $this->storeManager->getStores(true)) ? $storeId : null;
    }

    /**
     * The instant a stored UTC time names, or null when it names none
     *
     * @param string $sentAt
     * @return int|null Milliseconds since the Unix epoch
     */
    private function sentAtMs(string $sentAt): ?int
    {
        if (preg_match(self::SENT_AT_PATTERN, $sentAt, $parts) !== 1) {
            return null;
        }
        [, $year, $month, $day, $hour, $minute, $second] = array_map('intval', $parts);
        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return gmmktime($hour, $minute, $second, $month, $day, $year) * 1000;
    }
}
