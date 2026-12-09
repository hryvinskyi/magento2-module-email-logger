<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Resend;

use Magento\Framework\Mail\EmailMessageInterface;

/**
 * Tells the log which mail on its way to the transport is a resend of a logged one, and tells the resender which
 * activity the log recorded it as
 *
 * The marks are keyed by the mail object itself, so they are dropped with it. One instance serves the whole process:
 * it must stay a shared instance, or the resender would mark a mail the recorder never sees marked.
 */
class ResendMarks
{
    /**
     * @param \WeakMap<EmailMessageInterface,array{source:int,activity:int|null}> $marks An empty map of its own
     */
    public function __construct(private readonly \WeakMap $marks)
    {
    }

    /**
     * Mark the mail as a resend of the logged mail
     *
     * @param EmailMessageInterface $message
     * @param int $entryId The entry of the logged mail it resends
     * @return void
     */
    public function mark(EmailMessageInterface $message, int $entryId): void
    {
        $this->marks[$message] = ['source' => $entryId, 'activity' => null];
    }

    /**
     * The entry of the logged mail the mail resends
     *
     * @param EmailMessageInterface $message
     * @return int|null Null when the mail is no resend
     */
    public function sourceOf(EmailMessageInterface $message): ?int
    {
        return $this->marks[$message]['source'] ?? null;
    }

    /**
     * Note the activity the log recorded a resend as; a mail that is no resend is left unmarked
     *
     * @param EmailMessageInterface $message
     * @param int $activityId
     * @return void
     */
    public function recorded(EmailMessageInterface $message, int $activityId): void
    {
        $source = $this->sourceOf($message);
        if ($source !== null) {
            $this->marks[$message] = ['source' => $source, 'activity' => $activityId];
        }
    }

    /**
     * The activity the log recorded the resend as
     *
     * @param EmailMessageInterface $message
     * @return int|null Null while the log has recorded none
     */
    public function activityOf(EmailMessageInterface $message): ?int
    {
        return $this->marks[$message]['activity'] ?? null;
    }
}
