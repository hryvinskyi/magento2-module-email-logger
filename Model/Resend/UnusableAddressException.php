<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Resend;

/**
 * An address a mail cannot be sent to
 */
class UnusableAddressException extends \InvalidArgumentException
{
    /**
     * @param string $address
     * @param \Throwable|null $previous Why the address was refused
     */
    public function __construct(private readonly string $address, ?\Throwable $previous = null)
    {
        parent::__construct(
            sprintf('"%s" is not an email address a mail can be sent to.', $address),
            0,
            $previous
        );
    }

    /**
     * The address that was refused
     *
     * @return string
     */
    public function getAddress(): string
    {
        return $this->address;
    }
}
