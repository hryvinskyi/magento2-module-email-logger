<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;

/**
 * Reads a line of addresses, as mails were shown before every address had a row of its own, back into addresses
 *
 * Such a line names each address inside angle brackets, optionally preceded by a display name and a space, and joins
 * them with ", ". Each pair of brackets is one address; the text before it, without the separator that ends the
 * previous one, is its name, so a comma inside a name stays part of the name. Empty brackets name nobody.
 */
class LegacyAddressParser
{
    private const string ADDRESS_PATTERN = '/([^<>]*)<([^<>]*)>/';
    private const string LEADING_SEPARATOR = '/^\s*,\s*/';

    /**
     * @param EmailAddressInterfaceFactory $addressFactory
     * @param MailAddressInterfaceFactory $mailAddressFactory
     */
    public function __construct(
        private readonly EmailAddressInterfaceFactory $addressFactory,
        private readonly MailAddressInterfaceFactory $mailAddressFactory
    ) {
    }

    /**
     * Every address a waiting mail's lines name: its From line, then To, Cc and Bcc, each in order
     *
     * @param LegacyEntry $entry
     * @return list<EmailAddressInterface>
     */
    public function addressesOf(LegacyEntry $entry): array
    {
        return [
            ...$this->parse($entry->sender, AddressRole::From),
            ...$this->parse($entry->recipients, AddressRole::To),
            ...$this->parse($entry->cc, AddressRole::Cc),
            ...$this->parse($entry->bcc, AddressRole::Bcc),
        ];
    }

    /**
     * The addresses a line names, in order, each under the given header
     *
     * @param string $display
     * @param AddressRole $role
     * @return list<EmailAddressInterface>
     */
    public function parse(string $display, AddressRole $role): array
    {
        if (preg_match_all(self::ADDRESS_PATTERN, $display, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        $addresses = [];
        foreach ($matches as [, $name, $email]) {
            if (trim($email) === '') {
                continue;
            }
            $addresses[] = $this->addressFactory->create([
                'role' => $role,
                'address' => $this->mailAddressFactory->create([
                    'email' => $email,
                    'name' => (string) preg_replace(self::LEADING_SEPARATOR, '', $name),
                ]),
            ]);
        }

        return $addresses;
    }
}
