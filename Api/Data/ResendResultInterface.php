<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

/**
 * What became of a resent mail, and whether the log recorded it
 *
 * A result never says two things at once: a mail sent to its own recipients has no reason and no other addresses, a
 * held one has a reason and no addresses, and one sent elsewhere has a reason and the addresses it went to.
 *
 * @api
 */
interface ResendResultInterface
{
    /**
     * Whether the mail went to its recipients, was held back, or went to other addresses
     *
     * @return ResendOutcome
     */
    public function getOutcome(): ResendOutcome;

    /**
     * Why the mail was held back or went elsewhere, as a sentence for people, already translated
     *
     * @return string|null Null exactly when the mail went to its own recipients
     */
    public function getReason(): ?string;

    /**
     * The addresses the mail went to instead of its recipients
     *
     * @return list<string> Empty unless the mail went elsewhere
     */
    public function getDeliveredTo(): array;

    /**
     * The activity the log recorded the resent mail as
     *
     * @return int|null Null when the log recorded none: logging is off for the store view, the journal is off, or
     *     recording failed
     */
    public function getActivityId(): ?int;
}
