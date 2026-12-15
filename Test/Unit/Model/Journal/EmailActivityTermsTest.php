<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Journal;

use Hryvinskyi\ActivityLog\Api\Data\Outcome;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Journal\EmailActivityTerms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * How a logged mail is described in the activity journal: its subject is the action, its status the outcome and the
 * reason it was not sent the message, each within the journal's limits
 */
class EmailActivityTermsTest extends TestCase
{
    /**
     * @return array<string, array{EmailStatus, Outcome}>
     */
    public static function statuses(): array
    {
        return [
            'a sent mail succeeded' => [EmailStatus::Sent, Outcome::Success],
            'a refused mail failed' => [EmailStatus::Failed, Outcome::Failure],
            'a mail held back by the store was denied' => [EmailStatus::NotSent, Outcome::Denied],
        ];
    }

    /**
     * @dataProvider statuses
     */
    #[DataProvider('statuses')]
    public function testEveryStatusHasItsOutcome(EmailStatus $status, Outcome $outcome): void
    {
        self::assertSame($outcome, (new EmailActivityTerms())->outcome($status));
    }

    public function testASubjectLongerThanTheJournalAllowsIsCutToItsLimitInCharacters(): void
    {
        $action = (new EmailActivityTerms())->action('  ' . str_repeat('ж', 300) . '  ');

        self::assertSame(str_repeat('ж', 255), $action);
    }

    public function testABlankSubjectIsNamedAsNoSubject(): void
    {
        self::assertSame('(no subject)', (new EmailActivityTerms())->action(" \t "));
    }

    public function testAReasonLongerThanTheJournalAllowsIsCut(): void
    {
        $message = (new EmailActivityTerms())->message(str_repeat('é', 600));

        self::assertSame(str_repeat('é', 500), $message);
    }

    public function testAnEmptyReasonIsNoMessage(): void
    {
        self::assertNull((new EmailActivityTerms())->message(''));
    }
}
