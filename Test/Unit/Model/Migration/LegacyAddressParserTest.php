<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Migration;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterfaceFactory;
use Hryvinskyi\EmailLogger\Model\Data\EmailAddress;
use Hryvinskyi\EmailLogger\Model\Migration\LegacyAddressParser;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;
use Hryvinskyi\EmailTransport\Model\Data\MailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A line of addresses as mails were shown before addresses had a table of their own — "Name <address>" or
 * "<address>", joined by ", " — is read back into one address per pair of angle brackets, each with the name before it
 */
class LegacyAddressParserTest extends TestCase
{
    /**
     * @return array<string, array{string, list<array{string, string|null}>}>
     */
    public static function lines(): array
    {
        return [
            'a name before the address is its name' => [
                'Jane Doe <jane@example.com>',
                [['jane@example.com', 'Jane Doe']],
            ],
            'an address with nothing before it has no name' => [
                '<jane@example.com>',
                [['jane@example.com', null]],
            ],
            'the separator is no part of the next name, and a comma inside a name is' => [
                'Store Team <store@example.com>, <bare@example.com>, Doe, John <john@example.com>',
                [
                    ['store@example.com', 'Store Team'],
                    ['bare@example.com', null],
                    ['john@example.com', 'Doe, John'],
                ],
            ],
            'an empty line names nobody' => ['', []],
            'empty brackets name nobody and the other addresses are kept' => [
                'Nobody <>, Jane <jane@example.com>',
                [['jane@example.com', 'Jane']],
            ],
        ];
    }

    /**
     * @dataProvider lines
     * @param string $line
     * @param list<array{string, string|null}> $expected Address and name of each address, in order
     */
    #[DataProvider('lines')]
    public function testALineIsReadBackIntoItsAddresses(string $line, array $expected): void
    {
        $addresses = $this->parser()->parse($line, AddressRole::Cc);

        self::assertSame(
            array_map(static fn (array $address): array => [AddressRole::Cc, ...$address], $expected),
            array_map(
                static fn (EmailAddressInterface $address): array => [
                    $address->getRole(),
                    $address->getEmail(),
                    $address->getName(),
                ],
                $addresses
            )
        );
    }

    /**
     * @return LegacyAddressParser
     */
    private function parser(): LegacyAddressParser
    {
        $addresses = $this->createMock(EmailAddressInterfaceFactory::class);
        $addresses->method('create')->willReturnCallback(
            static fn (array $data): EmailAddressInterface => (new \ReflectionClass(EmailAddress::class))
                ->newInstanceArgs($data)
        );
        $mailAddresses = $this->createMock(MailAddressInterfaceFactory::class);
        $mailAddresses->method('create')->willReturnCallback(
            static fn (array $data): MailAddressInterface => (new \ReflectionClass(MailAddress::class))
                ->newInstanceArgs($data)
        );

        return new LegacyAddressParser($addresses, $mailAddresses);
    }
}
