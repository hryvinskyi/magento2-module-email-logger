<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Recording;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailTransport\Api\Data\DeliveryNoteInterface;
use Hryvinskyi\EmailTransport\Api\Data\DeliveryOutcome;
use Hryvinskyi\EmailTransport\Api\DeliveryVerdictInterface;

/**
 * How a mail the transport returned from is logged, from the note that decides what became of it
 *
 * A held mail was handed to no mail server: it is not sent, for the hold's reason. A redirected mail went out to other
 * recipients: it is sent, and the reason names where it went, followed by the redirect's own reason. A mail no note
 * decides is sent as it was addressed. Which note decides is the delivery verdict's rule.
 */
class NotedDelivery
{
    /**
     * @param DeliveryVerdictInterface $verdict
     */
    public function __construct(private readonly DeliveryVerdictInterface $verdict)
    {
    }

    /**
     * The status the mail is logged with
     *
     * @param list<DeliveryNoteInterface> $notes
     * @return EmailStatus
     */
    public function status(array $notes): EmailStatus
    {
        return $this->verdict->decisive($notes)?->getOutcome() === DeliveryOutcome::Held
            ? EmailStatus::NotSent
            : EmailStatus::Sent;
    }

    /**
     * Why the mail was held back or went elsewhere; null for a mail that went out as it was addressed
     *
     * @param list<DeliveryNoteInterface> $notes
     * @return string|null
     */
    public function reason(array $notes): ?string
    {
        $note = $this->verdict->decisive($notes);
        if ($note === null || $note->getOutcome() === DeliveryOutcome::Held) {
            return $note?->getReason();
        }

        return (string) __(
            'Delivered to %1 instead of the recipients.',
            implode(', ', $note->getDeliveredTo())
        ) . ' ' . $note->getReason();
    }
}
