<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Journal;

use Hryvinskyi\ActivityLog\Api\Data\Outcome;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;

/**
 * How a logged mail is described in the activity journal, for every mail that is journaled
 *
 * The action is the mail's subject, the outcome follows its status, and the message is the reason it failed or was
 * held back; each is kept within what the journal accepts.
 */
class EmailActivityTerms
{
    /**
     * Longest action the journal stores
     */
    private const int ACTION_MAX_LENGTH = 255;

    /**
     * Longest message shown with an activity
     */
    private const int MESSAGE_MAX_LENGTH = 500;

    /**
     * The action of the mail's activity: its subject, never empty
     *
     * @param string $subject
     * @return string
     */
    public function action(string $subject): string
    {
        $subject = trim($subject);
        if ($subject === '') {
            return (string) __('(no subject)');
        }

        return mb_substr($subject, 0, self::ACTION_MAX_LENGTH);
    }

    /**
     * The outcome of the mail's activity
     *
     * A mail held back by the store is "denied": nothing was sent, so nothing can have reached anyone.
     *
     * @param EmailStatus $status
     * @return Outcome
     */
    public function outcome(EmailStatus $status): Outcome
    {
        return match ($status) {
            EmailStatus::Sent => Outcome::Success,
            EmailStatus::Failed => Outcome::Failure,
            EmailStatus::NotSent => Outcome::Denied,
        };
    }

    /**
     * The message of the mail's activity: why it failed or was held back, or null when there is no reason
     *
     * @param string|null $reason
     * @return string|null
     */
    public function message(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }

        return mb_substr($reason, 0, self::MESSAGE_MAX_LENGTH);
    }
}
