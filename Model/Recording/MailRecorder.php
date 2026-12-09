<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Recording;

use Hryvinskyi\ActivityLog\Api\ActivityBuilderInterface;
use Hryvinskyi\ActivityLog\Api\ActivityRecorderInterface;
use Hryvinskyi\ActivityLog\Api\ActivityRepositoryInterface;
use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Journal\EmailActivityTerms;
use Hryvinskyi\EmailLogger\Model\Journal\EmailChannel;
use Hryvinskyi\EmailLogger\Model\Storage\EntryWriter;
use Hryvinskyi\EmailTransport\Api\Data\MailSnapshotInterface;
use Psr\Log\LoggerInterface;

/**
 * Records a mail: an activity of the "email" channel in the journal, and the mail's entry linked to it
 *
 * Nothing is stored when the journal records nothing: an entry lives as long as its activity. An activity is never
 * left without its entry either: when the entry cannot be stored, the activity just recorded is removed again, since
 * nothing else would ever remove it or find it for the person the mail was sent to. Recording never throws; a failure
 * to record is logged.
 */
class MailRecorder
{
    /**
     * @param EntryAssembler $entryAssembler
     * @param EmailActivityTerms $terms
     * @param ActivityBuilderInterface $activityBuilder
     * @param ActivityRecorderInterface $activityRecorder
     * @param ActivityRepositoryInterface $activityRepository
     * @param EntryWriter $entryWriter
     * @param MillisecondClockInterface $clock
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly EntryAssembler $entryAssembler,
        private readonly EmailActivityTerms $terms,
        private readonly ActivityBuilderInterface $activityBuilder,
        private readonly ActivityRecorderInterface $activityRecorder,
        private readonly ActivityRepositoryInterface $activityRepository,
        private readonly EntryWriter $entryWriter,
        private readonly MillisecondClockInterface $clock,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Record how sending the mail ended
     *
     * @param MailSnapshotInterface $mail The mail as it was before it was sent
     * @param int $storeId The store view the mail was sent from
     * @param EmailStatus $status
     * @param string|null $reason Why the mail failed, was held back or went elsewhere
     * @param int $startedAtMs When sending began, in milliseconds since the Unix epoch
     * @param int|null $resentFromEntryId The logged mail this one resends, or null when it is no resend
     * @return int|null The activity the mail was recorded as, or null when it was not recorded
     */
    public function record(
        MailSnapshotInterface $mail,
        int $storeId,
        EmailStatus $status,
        ?string $reason,
        int $startedAtMs,
        ?int $resentFromEntryId = null
    ): ?int {
        try {
            $entry = $this->entryAssembler->assemble(
                $mail,
                $storeId,
                $status,
                $reason,
                $startedAtMs,
                $resentFromEntryId
            );
            $activity = $this->activityBuilder->build(
                EmailChannel::CODE,
                $this->terms->action($entry->subject),
                $this->terms->outcome($status),
                null,
                (float) max(0, $this->clock->nowMs() - $startedAtMs),
                $this->terms->message($reason),
                $startedAtMs
            );
            $activityId = $this->activityRecorder->record($activity);
            if ($activityId === null) {
                return null;
            }

            try {
                $this->entryWriter->add($entry, $activityId, $activity->getCorrelationId());
            } catch (\Throwable $exception) {
                $this->forget($activityId);
                throw $exception;
            }

            return $activityId;
        } catch (\Throwable $exception) {
            $this->logger->error('The email could not be logged.', ['exception' => $exception]);

            return null;
        }
    }

    /**
     * Remove an activity whose entry could not be stored; a failure to remove it is logged
     *
     * @param int $activityId
     * @return void
     */
    private function forget(int $activityId): void
    {
        try {
            $this->activityRepository->deleteByIds([$activityId]);
        } catch (\Throwable $exception) {
            $this->logger->error(
                'The activity of an email that could not be logged could not be removed.',
                ['activity_id' => $activityId, 'exception' => $exception]
            );
        }
    }
}
