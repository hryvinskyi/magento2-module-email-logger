<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\ResendOutcome;
use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterface;
use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterfaceFactory;
use Hryvinskyi\EmailLogger\Model\Resend\ResendResult;
use Hryvinskyi\EmailLogger\Model\Resend\ResendResults;
use Hryvinskyi\EmailTransport\Api\Data\DeliveryNoteInterface;
use Hryvinskyi\EmailTransport\Api\Data\DeliveryOutcome;
use Hryvinskyi\EmailTransport\Model\Data\DeliveryNote;
use Hryvinskyi\EmailTransport\Model\DeliveryVerdict;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What became of a resent mail follows the note that decides it: a hold means it was not sent, for the hold's reason;
 * a redirect means it went to other addresses, saying where and why; no deciding note means it went to its own
 * recipients
 */
class ResendResultsTest extends TestCase
{
    private const HOLD_REASON = 'Mail of this environment is not sent.';
    private const REDIRECT_REASON = 'Mail of this environment goes to the QA mailbox.';
    private const QA = 'qa@example.com';

    /**
     * @return array<string, array{list<DeliveryNoteInterface>, array{ResendOutcome, string|null, list<string>}}>
     */
    public static function notes(): array
    {
        $held = new DeliveryNote(DeliveryOutcome::Held, self::HOLD_REASON);
        $redirected = new DeliveryNote(DeliveryOutcome::Redirected, self::REDIRECT_REASON, [self::QA]);

        return [
            'no note: sent to its own recipients' => [[], [ResendOutcome::Sent, null, []]],
            'a hold: not sent, for its reason' => [[$held], [ResendOutcome::Held, self::HOLD_REASON, []]],
            'a redirect: sent elsewhere, saying where and why' => [
                [$redirected],
                [ResendOutcome::Redirected, self::REDIRECT_REASON, [self::QA]],
            ],
        ];
    }

    /**
     * @dataProvider notes
     * @param list<DeliveryNoteInterface> $notes
     * @param array{ResendOutcome, string|null, list<string>} $expected
     */
    #[DataProvider('notes')]
    public function testWhatBecameOfTheResendIsReadFromTheNotesLeftOnIt(array $notes, array $expected): void
    {
        $result = $this->results()->of($notes, null);

        self::assertSame($expected, [$result->getOutcome(), $result->getReason(), $result->getDeliveredTo()]);
    }

    /**
     * @return ResendResults
     */
    private function results(): ResendResults
    {
        $factory = $this->createMock(ResendResultInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(
            static fn (array $data): ResendResultInterface => (new \ReflectionClass(ResendResult::class))
                ->newInstanceArgs($data)
        );

        return new ResendResults($factory, new DeliveryVerdict());
    }
}
