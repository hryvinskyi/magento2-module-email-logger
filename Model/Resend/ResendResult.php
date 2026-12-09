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

/**
 * What became of a resent mail; created through the generated ResendResultInterfaceFactory with the arguments
 * "outcome", "reason", "deliveredTo" and "activityId"
 */
class ResendResult implements ResendResultInterface
{
    /**
     * @param ResendOutcome $outcome
     * @param string|null $reason Why the mail was held back or went elsewhere; null when it went to its recipients
     * @param list<string> $deliveredTo Where a mail that went elsewhere went; empty otherwise
     * @param int|null $activityId The activity the log recorded the mail as, or null when it recorded none
     * @throws \InvalidArgumentException When the reason or the addresses contradict the outcome
     */
    public function __construct(
        private readonly ResendOutcome $outcome,
        private readonly ?string $reason,
        private readonly array $deliveredTo,
        private readonly ?int $activityId
    ) {
        if (($reason === null) !== ($outcome === ResendOutcome::Sent)) {
            throw new \InvalidArgumentException('Only a resend that did not reach its recipients has a reason.');
        }
        if ($reason !== null && trim($reason) === '') {
            throw new \InvalidArgumentException('The reason of a resend says why.');
        }
        if (($deliveredTo === []) === ($outcome === ResendOutcome::Redirected)) {
            throw new \InvalidArgumentException('Exactly a resend that went elsewhere names where it went.');
        }
    }

    /**
     * @inheritDoc
     */
    public function getOutcome(): ResendOutcome
    {
        return $this->outcome;
    }

    /**
     * @inheritDoc
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * @inheritDoc
     */
    public function getDeliveredTo(): array
    {
        return $this->deliveredTo;
    }

    /**
     * @inheritDoc
     */
    public function getActivityId(): ?int
    {
        return $this->activityId;
    }
}
