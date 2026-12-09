<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Migration;

use Hryvinskyi\ActivityLog\Api\ActivityRecorderInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyActivity;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyAddressParser;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyContent;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntry;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntryCompletion;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyEntrySource;
use Hryvinskyi\EmailLogger\Model\Storage\EntryWriter;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;

/**
 * A mail is completed only in a transaction of its own: inside a transaction someone else opened, a mail whose link
 * another run took first could only mark that transaction rolled back, so the completion is refused before anything
 * is recorded or a transaction is begun
 */
class LegacyEntryCompletionTest extends TestCase
{
    public function testACompletionInsideAnotherTransactionIsRefusedBeforeAnythingIsRecorded(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(1);
        $connection->expects(self::never())->method('beginTransaction');
        $resourceConnection = $this->createStub(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $recorder = $this->createMock(ActivityRecorderInterface::class);
        $recorder->expects(self::never())->method('record');
        $completion = new LegacyEntryCompletion(
            $resourceConnection,
            $this->createStub(LegacyEntrySource::class),
            $this->createStub(LegacyActivity::class),
            $recorder,
            $this->createStub(LegacyAddressParser::class),
            $this->createStub(LegacyContent::class),
            $this->createStub(EntryWriter::class)
        );

        $this->expectException(\LogicException::class);

        $completion->complete(new LegacyEntry(
            id: 7,
            sender: '<store@example.com>',
            recipients: '<jane@example.com>',
            cc: '',
            bcc: '',
            subject: 'Your order',
            content: null,
            contentDecoded: false,
            storeId: 1,
            status: EmailStatus::Sent,
            statusMessage: null,
            sentAt: '2025-01-15 10:00:00',
            hasAddresses: false
        ));
    }
}
