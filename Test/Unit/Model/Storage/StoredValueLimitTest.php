<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Storage;

use Hryvinskyi\EmailLogger\Model\Storage\StoredValueLimit;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A value is stored only when the statement that stores it fits the database server's packet size with a megabyte to
 * spare even when every byte of it reaches the server escaped, as two bytes; whatever cap it is given beside that,
 * the smaller one holds. When the server's packet size cannot be read, a 16 MB packet is assumed.
 */
class StoredValueLimitTest extends TestCase
{
    private const MB = 1048576;
    private const CAP = 10 * self::MB;

    /**
     * @return array<string, array{\Closure(AdapterInterface&MockObject): void, int}>
     */
    public static function packetSizes(): array
    {
        return [
            'a packet that holds the cap twice over and the margin leaves the cap as it is' => [
                static function (AdapterInterface&MockObject $connection): void {
                    $connection->method('fetchOne')->willReturn((string) (2 * self::CAP + self::MB));
                },
                self::CAP,
            ],
            'a packet one byte smaller holds one byte less than the cap' => [
                static function (AdapterInterface&MockObject $connection): void {
                    $connection->method('fetchOne')->willReturn((string) (2 * self::CAP + self::MB - 1));
                },
                self::CAP - 1,
            ],
            'a read that fails assumes a 16 MB packet' => [
                static function (AdapterInterface&MockObject $connection): void {
                    $connection->method('fetchOne')->willThrowException(new \RuntimeException('Gone away'));
                },
                intdiv(15 * self::MB, 2),
            ],
            'a read that returns no number assumes a 16 MB packet' => [
                static function (AdapterInterface&MockObject $connection): void {
                    $connection->method('fetchOne')->willReturn(false);
                },
                intdiv(15 * self::MB, 2),
            ],
        ];
    }

    /**
     * @dataProvider packetSizes
     * @param \Closure(AdapterInterface&MockObject): void $server
     * @param int $expected
     */
    #[DataProvider('packetSizes')]
    public function testTheLargestValueStoredIsBoundByTheServersPacketSizeAtTwiceItsBytes(
        \Closure $server,
        int $expected
    ): void {
        $connection = $this->createMock(AdapterInterface::class);
        $server($connection);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);

        self::assertSame($expected, (new StoredValueLimit($resourceConnection))->bytes(self::CAP));
    }
}
