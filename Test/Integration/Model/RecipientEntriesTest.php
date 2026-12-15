<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\RecipientEntriesInterface;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The entries of a mailbox are the ones that had its address as To, Cc, Bcc or Reply-To, never as From, whatever the
 * letter case, each once, newest first, and limited to the store views the caller does not leave out
 */
#[DbIsolation(true)]
class RecipientEntriesTest extends TestCase
{
    private const ADDRESS = 'subject@example.com';

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var EmailEntries|null
     */
    private ?EmailEntries $entries = null;

    /**
     * @var RecipientEntriesInterface|null
     */
    private ?RecipientEntriesInterface $recipientEntries = null;

    protected function setUp(): void
    {
        $this->entries = $this->created(EmailEntries::class);
        $this->recipientEntries = $this->service(RecipientEntriesInterface::class);
    }

    public function testAnAddressMatchesItsEntriesAsToCcBccAndReplyToWhateverItsLetterCaseButNotAsFrom(): void
    {
        $owned = [
            $this->entryTo(AddressRole::To, 'Subject@Example.com'),
            $this->entryTo(AddressRole::Cc, self::ADDRESS),
            $this->entryTo(AddressRole::Bcc, 'SUBJECT@EXAMPLE.COM'),
            $this->entryTo(AddressRole::ReplyTo, self::ADDRESS),
        ];
        $this->entryTo(AddressRole::From, self::ADDRESS);
        $this->entryTo(AddressRole::To, 'someone-else@example.com');
        sort($owned);

        $asked = '  SUBJECT@example.COM ';
        self::assertSame($owned, $this->sorted($this->recipientEntries()->ids($asked)));
        self::assertSame($owned, $this->sorted($this->idsOf($this->recipientEntries()->find($asked))));
        self::assertSame(4, $this->recipientEntries()->count($asked));
    }

    public function testAnEntryWithTheAddressUnderSeveralRolesIsReturnedOnce(): void
    {
        $entryId = $this->entries()->unjournaled($this->entries()->mail(addresses: [
            $this->entries()->address(AddressRole::To, self::ADDRESS),
            $this->entries()->address(AddressRole::Cc, self::ADDRESS),
            $this->entries()->address(AddressRole::Bcc, self::ADDRESS),
        ]));

        self::assertSame([$entryId], $this->recipientEntries()->ids(self::ADDRESS));
        self::assertSame([$entryId], $this->idsOf($this->recipientEntries()->find(self::ADDRESS)));
        self::assertSame(1, $this->recipientEntries()->count(self::ADDRESS));
    }

    public function testExcludedStoreViewsLeaveOutTheirEntriesWhileStoreZeroAndAnUnknownStoreViewStayIn(): void
    {
        $this->entryTo(AddressRole::To, self::ADDRESS, 1);
        $kept = [
            $this->entryTo(AddressRole::To, self::ADDRESS, 0),
            $this->entryTo(AddressRole::To, self::ADDRESS, 9999),
        ];
        sort($kept);

        self::assertSame($kept, $this->sorted($this->recipientEntries()->ids(self::ADDRESS, [1])));
        self::assertSame($kept, $this->sorted($this->idsOf($this->recipientEntries()->find(self::ADDRESS, [1]))));
        self::assertSame(2, $this->recipientEntries()->count(self::ADDRESS, [1]));
    }

    public function testEntriesAreFoundNewestFirst(): void
    {
        $newer = $this->entryTo(AddressRole::To, self::ADDRESS, 1, '2026-02-01 08:00:00');
        $older = $this->entryTo(AddressRole::To, self::ADDRESS, 1, '2026-01-01 08:00:00');

        self::assertSame([$newer, $older], $this->idsOf($this->recipientEntries()->find(self::ADDRESS)));
    }

    /**
     * Store a mail that had one address under one role
     *
     * @param AddressRole $role
     * @param string $email
     * @param int $storeId
     * @param string $sentAt
     * @return int
     */
    private function entryTo(
        AddressRole $role,
        string $email,
        int $storeId = 1,
        string $sentAt = '2026-01-01 10:00:00'
    ): int {
        return $this->entries()->unjournaled($this->entries()->mail(
            addresses: [$this->entries()->address($role, $email)],
            storeId: $storeId,
            sentAt: $sentAt
        ));
    }

    /**
     * @param list<EmailLogEntryInterface> $entries
     * @return list<int>
     */
    private function idsOf(array $entries): array
    {
        return array_map(static fn (EmailLogEntryInterface $entry): int => $entry->getId(), $entries);
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    /**
     * A new object from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function created(string $type): object
    {
        $object = Bootstrap::getObjectManager()->create($type);
        self::assertInstanceOf($type, $object);

        return $object;
    }

    /**
     * A service from the application's object manager, of the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function service(string $type): object
    {
        $service = Bootstrap::getObjectManager()->get($type);
        self::assertInstanceOf($type, $service);

        return $service;
    }

    /**
     * @return EmailEntries
     */
    private function entries(): EmailEntries
    {
        return $this->entries ?? self::fail('The entries are set before each test.');
    }

    /**
     * @return RecipientEntriesInterface
     */
    private function recipientEntries(): RecipientEntriesInterface
    {
        return $this->recipientEntries ?? self::fail('The recipient entries are set before each test.');
    }
}
