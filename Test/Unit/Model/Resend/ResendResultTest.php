<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\ResendOutcome;
use Hryvinskyi\EmailLogger\Model\Resend\ResendResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A resend's result cannot say two things at once: a mail sent to its own recipients carries no reason and no
 * addresses, a held one carries its reason and no addresses, and one sent elsewhere carries its reason and where it
 * went
 */
class ResendResultTest extends TestCase
{
    /**
     * @return array<string, array{ResendOutcome, string|null, list<string>}>
     */
    public static function contradictions(): array
    {
        return [
            'a mail sent to its own recipients with a reason' => [ResendOutcome::Sent, 'Why not.', []],
            'a held mail without a reason' => [ResendOutcome::Held, null, []],
            'a reason that says nothing' => [ResendOutcome::Held, ' ', []],
            'a held mail with addresses it went to' => [ResendOutcome::Held, 'Why not.', ['qa@example.com']],
            'a mail sent elsewhere without where it went' => [ResendOutcome::Redirected, 'Why not.', []],
        ];
    }

    /**
     * @dataProvider contradictions
     * @param ResendOutcome $outcome
     * @param string|null $reason
     * @param list<string> $deliveredTo
     */
    #[DataProvider('contradictions')]
    public function testAResultThatContradictsItsOutcomeIsRefused(
        ResendOutcome $outcome,
        ?string $reason,
        array $deliveredTo
    ): void {
        $this->expectException(\InvalidArgumentException::class);

        new ResendResult($outcome, $reason, $deliveredTo, null);
    }
}
