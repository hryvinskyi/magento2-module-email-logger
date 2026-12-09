<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\ResendOutcome;
use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterface;
use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\DeliveryNoteInterface;
use Hryvinskyi\EmailTransport\Api\Data\DeliveryOutcome;
use Hryvinskyi\EmailTransport\Api\DeliveryVerdictInterface;

/**
 * What became of a resent mail, read from the note that decides it, as the log reads it: a hold means it was not
 * sent; a redirect means it went to other addresses; no deciding note means it went to its own recipients
 */
class ResendResults
{
    /**
     * @param ResendResultInterfaceFactory $resultFactory
     * @param DeliveryVerdictInterface $verdict
     */
    public function __construct(
        private readonly ResendResultInterfaceFactory $resultFactory,
        private readonly DeliveryVerdictInterface $verdict
    ) {
    }

    /**
     * The result of a resend the transport returned from
     *
     * @param list<DeliveryNoteInterface> $notes The notes left on the mail
     * @param int|null $activityId The activity the log recorded the mail as, or null when it recorded none
     * @return ResendResultInterface
     */
    public function of(array $notes, ?int $activityId): ResendResultInterface
    {
        $note = $this->verdict->decisive($notes);

        return $this->resultFactory->create([
            'outcome' => match ($note?->getOutcome()) {
                null => ResendOutcome::Sent,
                DeliveryOutcome::Held => ResendOutcome::Held,
                DeliveryOutcome::Redirected => ResendOutcome::Redirected,
            },
            'reason' => $note?->getReason(),
            'deliveredTo' => $note?->getDeliveredTo() ?? [],
            'activityId' => $activityId,
        ]);
    }
}
