<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Recording;

use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\EmailLogger\Api\ConfigInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Resend\ResendMarks;
use Hryvinskyi\EmailTransport\Api\Data\MailSnapshotInterface;
use Hryvinskyi\EmailTransport\Api\DeliveryNotesInterface;
use Hryvinskyi\EmailTransport\Api\FailureReasonInterface;
use Hryvinskyi\EmailTransport\Api\MessageReaderInterface;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Sends a mail and records how sending it ended, as the settings of the store view it is sent from say
 *
 * The mail is read before it is handed to the transport, so the log keeps the recipients and the subject its sender
 * gave it even when a plugin closer to the transport rewrites them. The mail is handed to the transport exactly once,
 * and the transport's own exception is the only one its sender ever sees, unchanged. Every step of recording, before
 * the send and after it, is logged and swallowed when it fails: a failure before the send leaves the mail unrecorded
 * but still sent, and a failure after a mail went out never makes it look failed to its sender, who might send it
 * again.
 *
 * A send that returns is recorded from the notes the transport's plugins left about the mail: held back, sent
 * elsewhere, or sent as it was addressed.
 *
 * A mail marked as a resend of a logged mail is recorded as such, and the activity it was recorded as is noted on its
 * mark for the one who resent it.
 */
class RecordedSending
{
    /**
     * @param StoreManagerInterface $storeManager
     * @param ConfigInterface $config
     * @param MillisecondClockInterface $clock
     * @param MessageReaderInterface $messageReader
     * @param DeliveryNotesInterface $deliveryNotes
     * @param NotedDelivery $notedDelivery
     * @param MailRecorder $recorder
     * @param ResendMarks $resendMarks
     * @param FailureReasonInterface $failureReason
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ConfigInterface $config,
        private readonly MillisecondClockInterface $clock,
        private readonly MessageReaderInterface $messageReader,
        private readonly DeliveryNotesInterface $deliveryNotes,
        private readonly NotedDelivery $notedDelivery,
        private readonly MailRecorder $recorder,
        private readonly ResendMarks $resendMarks,
        private readonly FailureReasonInterface $failureReason,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Send the mail through the given call to the transport, and record it
     *
     * @param EmailMessageInterface $message
     * @param \Closure $send Hands the mail to the transport
     * @return void
     * @throws \Throwable What the transport throws, unchanged
     */
    public function send(EmailMessageInterface $message, \Closure $send): void
    {
        $sending = $this->begin($message);
        if ($sending === null) {
            $send();

            return;
        }

        try {
            $send();
        } catch (\Throwable $failure) {
            if ($sending['logsFailures']) {
                $this->recordFailure(
                    $message,
                    $sending['mail'],
                    $sending['storeId'],
                    $failure,
                    $sending['startedAtMs']
                );
            }

            throw $failure;
        }

        $this->recordReturned($message, $sending['mail'], $sending['storeId'], $sending['startedAtMs']);
    }

    /**
     * What recording the mail needs to know before it is sent, or null when it is not recorded
     *
     * @param EmailMessageInterface $message
     * @return array{mail: MailSnapshotInterface, storeId: int, logsFailures: bool, startedAtMs: int}|null
     */
    private function begin(EmailMessageInterface $message): ?array
    {
        try {
            $storeId = (int) $this->storeManager->getStore()->getId();
            if (!$this->config->isEnabled($storeId)) {
                return null;
            }

            return [
                'mail' => $this->messageReader->read($message),
                'storeId' => $storeId,
                'logsFailures' => $this->config->logsFailures($storeId),
                'startedAtMs' => $this->clock->nowMs(),
            ];
        } catch (\Throwable $exception) {
            $this->logFailure($exception);

            return null;
        }
    }

    /**
     * Record a mail the transport returned from, as the notes about it say it ended
     *
     * @param EmailMessageInterface $message
     * @param MailSnapshotInterface $mail
     * @param int $storeId
     * @param int $startedAtMs
     * @return void
     */
    private function recordReturned(
        EmailMessageInterface $message,
        MailSnapshotInterface $mail,
        int $storeId,
        int $startedAtMs
    ): void {
        try {
            $notes = $this->deliveryNotes->of($message);
            $activityId = $this->recorder->record(
                $mail,
                $storeId,
                $this->notedDelivery->status($notes),
                $this->notedDelivery->reason($notes),
                $startedAtMs,
                $this->resendMarks->sourceOf($message)
            );
            if ($activityId !== null) {
                $this->resendMarks->recorded($message, $activityId);
            }
        } catch (\Throwable $exception) {
            $this->logFailure($exception);
        }
    }

    /**
     * Record a mail the transport refused
     *
     * @param EmailMessageInterface $message
     * @param MailSnapshotInterface $mail
     * @param int $storeId
     * @param \Throwable $failure
     * @param int $startedAtMs
     * @return void
     */
    private function recordFailure(
        EmailMessageInterface $message,
        MailSnapshotInterface $mail,
        int $storeId,
        \Throwable $failure,
        int $startedAtMs
    ): void {
        try {
            $reason = $this->failureReason->describe($failure);
            $this->recorder->record(
                $mail,
                $storeId,
                EmailStatus::Failed,
                $reason,
                $startedAtMs,
                $this->resendMarks->sourceOf($message)
            );
        } catch (\Throwable $exception) {
            $this->logFailure($exception);
        }
    }

    /**
     * Log a step of recording that failed; the mail is not affected
     *
     * @param \Throwable $exception
     * @return void
     */
    private function logFailure(\Throwable $exception): void
    {
        $this->logger->error('The email could not be logged.', ['exception' => $exception]);
    }
}
