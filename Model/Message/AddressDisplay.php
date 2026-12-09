<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Message;

use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;

/**
 * Shows the addresses a mail names under one header as one line: "Name <address>", or "<address>" when no name was
 * given, separated by ", "
 *
 * The address is always inside angle brackets, so the line can be read back into addresses.
 */
class AddressDisplay
{
    private const string SEPARATOR = ', ';

    /**
     * The line of the addresses; empty when there are none
     *
     * @param list<MailAddressInterface> $addresses
     * @return string
     */
    public function format(array $addresses): string
    {
        $shown = [];
        foreach ($addresses as $address) {
            $name = $address->getName();
            $shown[] = ($name === null ? '' : $name . ' ') . '<' . $address->getEmail() . '>';
        }

        return implode(self::SEPARATOR, $shown);
    }
}
