<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Recording;

use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\EmailLogger\Api\ConfigInterface;
use Hryvinskyi\EmailLogger\Model\Recording\MailRecorder;
use Hryvinskyi\EmailLogger\Model\Recording\NotedDelivery;
use Hryvinskyi\EmailLogger\Model\Recording\RecordedSending;
use Hryvinskyi\EmailLogger\Model\Resend\ResendMarks;
use Hryvinskyi\EmailTransport\Api\Data\MailSnapshotInterface;
use Hryvinskyi\EmailTransport\Api\DeliveryNotesInterface;
use Hryvinskyi\EmailTransport\Api\FailureReasonInterface;
use Hryvinskyi\EmailTransport\Api\MessageReaderInterface;
use Hryvinskyi\EmailTransport\Model\DeliveryVerdict;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * A mail is sent exactly once and its sender never sees a failure of recording it: a mail that cannot be read before
 * it is sent goes out unrecorded, and a mail that went out is never reported as failed because what other plugins
 * noted about it could not be read afterwards
 */
class RecordedSendingTest extends TestCase
{
    /**
     * @return array<string, array{bool, bool}>
     */
    public static function failingReads(): array
    {
        return [
            'the mail cannot be read before it is sent' => [true, false],
            'the notes about the mail cannot be read after it went out' => [false, true],
        ];
    }

    /**
     * @dataProvider failingReads
     */
    #[DataProvider('failingReads')]
    public function testAFailedReadIsLoggedAndTheMailIsSentOnceAndNothingIsRecorded(
        bool $readFails,
        bool $notesFail
    ): void {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $config = $this->createMock(ConfigInterface::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('logsFailures')->willReturn(true);
        $clock = $this->createMock(MillisecondClockInterface::class);
        $clock->method('nowMs')->willReturn(1767261600000);
        $failure = new \RuntimeException('The mail could not be read.');
        $reader = $this->createMock(MessageReaderInterface::class);
        if ($readFails) {
            $reader->method('read')->willThrowException($failure);
        } else {
            $reader->method('read')->willReturn($this->createMock(MailSnapshotInterface::class));
        }
        $notes = $this->createMock(DeliveryNotesInterface::class);
        if ($notesFail) {
            $notes->method('of')->willThrowException($failure);
        }
        $recorder = $this->createMock(MailRecorder::class);
        $recorder->expects(self::never())->method('record');
        $logger = new class extends AbstractLogger {
            /**
             * @var list<array{mixed, string, array<mixed>}>
             */
            public array $records = [];

            /**
             * @param mixed $level
             * @param string|\Stringable $message
             * @param array<mixed> $context
             * @return void
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
        /** @var \WeakMap<EmailMessageInterface, array{source: int, activity: int|null}> $marks */
        $marks = new \WeakMap();
        $sending = new RecordedSending(
            storeManager: $storeManager,
            config: $config,
            clock: $clock,
            messageReader: $reader,
            deliveryNotes: $notes,
            notedDelivery: new NotedDelivery(new DeliveryVerdict()),
            recorder: $recorder,
            resendMarks: new ResendMarks($marks),
            failureReason: $this->createMock(FailureReasonInterface::class),
            logger: $logger
        );
        $sends = 0;

        $sending->send($this->createMock(EmailMessageInterface::class), static function () use (&$sends): void {
            $sends++;
        });

        self::assertSame(1, $sends, 'The mail is sent exactly once.');
        self::assertSame(
            [['error', 'The email could not be logged.', ['exception' => $failure]]],
            $logger->records
        );
    }
}
