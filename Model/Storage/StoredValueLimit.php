<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

use Magento\Framework\App\ResourceConnection;

/**
 * The largest value, a mail's content or a file's bytes, that one statement can store without endangering the
 * connection it is stored through
 *
 * A statement larger than the database server's max_allowed_packet makes the server close the connection. The log
 * writes inside its caller's transaction when one is open, so such a statement would lose that transaction and fail
 * every later query of the caller. The database adapter writes values into the statement escaped, and each NUL, quote,
 * backslash, carriage return, line feed and Ctrl-Z byte reaches the server as two bytes, so a value counts at twice its
 * size. A value is therefore stored only when twice its size, with a megabyte left for the rest of the statement, fits
 * the server's packet size. The packet size is read once per process; when it cannot be read, a 16 MB packet is
 * assumed, the size a database server commonly allows by default.
 */
class StoredValueLimit
{
    private const int MEGABYTE = 1048576;

    /**
     * Room left in a packet for the rest of the statement that stores the value
     */
    private const int STATEMENT_MARGIN = self::MEGABYTE;

    /**
     * The bytes each byte of a value can take in the statement once it is escaped
     */
    private const int ESCAPED_BYTES_PER_BYTE = 2;

    /**
     * The packet size assumed when the server's cannot be read
     */
    private const int ASSUMED_PACKET = 16 * self::MEGABYTE;

    /**
     * The largest value the server's packet size allows, once read
     *
     * @var int|null
     */
    private ?int $packetLimit = null;

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(private readonly ResourceConnection $resourceConnection)
    {
    }

    /**
     * The largest value to store, in bytes: the given cap, or less when the server's packet size demands it
     *
     * @param int $cap The most the value may hold otherwise, such as its column's size or a setting, in bytes
     * @return int
     */
    public function bytes(int $cap): int
    {
        $this->packetLimit ??= $this->largestValueIn($this->readPacket());

        return min($cap, $this->packetLimit);
    }

    /**
     * The largest value a statement of the given packet size can carry, every byte of it escaped
     *
     * @param int $packet
     * @return int
     */
    private function largestValueIn(int $packet): int
    {
        return max(0, intdiv($packet - self::STATEMENT_MARGIN, self::ESCAPED_BYTES_PER_BYTE));
    }

    /**
     * The server's packet size, or the assumed one when it cannot be read
     *
     * @return int
     */
    private function readPacket(): int
    {
        try {
            $packet = $this->resourceConnection->getConnection()->fetchOne('SELECT @@max_allowed_packet');
        } catch (\Throwable) {
            return self::ASSUMED_PACKET;
        }

        return is_numeric($packet) ? (int) $packet : self::ASSUMED_PACKET;
    }
}
