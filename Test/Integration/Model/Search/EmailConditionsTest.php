<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model\Search;

use Hryvinskyi\ActivityLog\Api\Search\ActivitySearchInterface;
use Hryvinskyi\ActivityLog\Api\Search\SearchExampleInterface;
use Hryvinskyi\ActivityLog\Model\Search\ExamplePool;
use Hryvinskyi\ActivityLog\Test\Integration\Model\Search\Fixture\SearchFixture;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Magento\Backend\Model\Auth;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\TestFramework\Bootstrap as TestBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Logged emails found by the addresses they named, through the Activity Log's real search, by a signed-in admin who
 * may view the email log
 *
 * The journal may hold other activities in the searched range; only the mails each test stores are compared.
 */
#[AppArea('adminhtml')]
#[DbIsolation(true)]
class EmailConditionsTest extends TestCase
{
    private const HOUR_MS = 3_600_000;
    private const EXAMPLE = 'Hryvinskyi\EmailLogger\Model\Search\Example\FailedThisWeek';

    /**
     * @var SearchFixture
     */
    private SearchFixture $search;

    /**
     * The activity of each stored mail, by the name the rows use
     *
     * @var array<string, int>
     */
    private array $mails = [];

    protected function setUp(): void
    {
        $auth = SearchFixture::service(Auth::class);
        $auth->login(TestBootstrap::ADMIN_NAME, TestBootstrap::ADMIN_PASSWORD);
        $this->search = new SearchFixture();
    }

    protected function tearDown(): void
    {
        $session = SearchFixture::service(Auth::class)->getAuthStorage();
        self::assertInstanceOf(AdminSession::class, $session);
        $session->destroy(['send_expire_cookie' => false]);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function recipients(): array
    {
        return [
            'an address in To' => ['ann@example.com', ['toAnn']],
            'an address in Cc, typed in capitals, and not the mail naming it in Reply-To' => [
                'BOB@example.com',
                ['ccBob'],
            ],
            'an address in Bcc' => ['cid@example.com', ['bccCid']],
            'an address in To, and not the mails it sent as From' => ['shop@example.com', ['toShop']],
        ];
    }

    /**
     * @param string $address
     * @param list<string> $expected
     */
    #[DataProvider('recipients')]
    public function testARecipientIsAnAddressTheMailWentToInToCcOrBcc(string $address, array $expected): void
    {
        $this->storeMails();

        self::assertSame($expected, $this->found([['to', $address]]));
    }

    public function testTheSenderIsTheFromAddressAndNoRecipient(): void
    {
        $this->storeMails();

        self::assertSame(
            ['annOther', 'bccCid', 'ccBob', 'toAnn'],
            $this->found([['from', 'shop@example.com']]),
            'The mail to the shop address is not one the shop sent'
        );
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function words(): array
    {
        return [
            'part of a recipient address' => ['other.test', ['annOther']],
            'part of a Reply-To address: every address the mail named counts' => ['bob@', ['ccBob', 'replyBob']],
            'an underscore is taken as typed, not as any character' => ['ann_o', ['underscored']],
        ];
    }

    /**
     * @param string $word
     * @param list<string> $expected
     */
    #[DataProvider('words')]
    public function testAWordOfFreeTextFindsTheMailsWhoseAddressHoldsIt(string $word, array $expected): void
    {
        $this->storeMails();

        self::assertSame($expected, $this->found([['text', $word]]));
    }

    public function testTheFailedEmailsExampleFindsAFailedMailAndNotASentOne(): void
    {
        $entries = $this->entries();
        [, $this->mails['failed']] = $entries->journaled($entries->mail(
            addresses: [$entries->address(AddressRole::To, 'ann@example.com')],
            subject: 'Your invoice',
            status: EmailStatus::Failed,
            statusMessage: 'The mail server refused the connection.'
        ));
        [, $this->mails['sent']] = $entries->journaled($entries->mail(
            addresses: [$entries->address(AddressRole::To, 'ann@example.com')],
            subject: 'Your invoice'
        ));

        $example = Bootstrap::getObjectManager()->get(self::EXAMPLE);
        self::assertInstanceOf(SearchExampleInterface::class, $example);
        self::assertContains($example, SearchFixture::service(ExamplePool::class)->all(), 'The page offers it');
        $chips = array_map(
            static fn (array $chip): array => [$chip['key'], $chip['value']],
            $example->getChips()
        );

        self::assertSame(['failed'], $this->found($chips));
    }

    /**
     * Store the mails the rows search: each names its addresses in one header only
     *
     * @return void
     */
    private function storeMails(): void
    {
        $entries = $this->entries();
        $mails = [
            'toAnn' => [[AddressRole::From, 'shop@example.com'], [AddressRole::To, 'ann@example.com']],
            'ccBob' => [[AddressRole::From, 'shop@example.com'], [AddressRole::Cc, 'bob@example.com']],
            'bccCid' => [[AddressRole::From, 'shop@example.com'], [AddressRole::Bcc, 'cid@example.com']],
            'replyBob' => [[AddressRole::ReplyTo, 'bob@example.com']],
            'annOther' => [[AddressRole::From, 'shop@example.com'], [AddressRole::To, 'ann@other.test']],
            'toShop' => [[AddressRole::From, 'noreply@example.com'], [AddressRole::To, 'shop@example.com']],
            'underscored' => [[AddressRole::To, 'ann_o@example.com']],
        ];
        foreach ($mails as $name => $addresses) {
            [, $this->mails[$name]] = $entries->journaled($entries->mail(
                addresses: array_map(
                    static fn (array $address) => $entries->address($address[0], $address[1]),
                    $addresses
                ),
                subject: 'Your order'
            ));
        }
    }

    /**
     * The names of the stored mails a search finds in the last seven days, sorted
     *
     * @param list<array{0: string, 1: string}> $chips
     * @return list<string>
     */
    private function found(array $chips): array
    {
        $nowMs = (int) floor(microtime(true) * 1000);
        $page = SearchFixture::service(ActivitySearchInterface::class)->search(
            $this->search->request($nowMs - 7 * 24 * self::HOUR_MS, $nowMs + self::HOUR_MS, $chips, false, 200)
        );
        $byActivity = array_flip($this->mails);
        $names = [];
        foreach ($this->search->ids($page) as $activityId) {
            if (isset($byActivity[$activityId])) {
                $names[] = $byActivity[$activityId];
            }
        }
        sort($names);

        return $names;
    }

    /**
     * @return EmailEntries
     */
    private function entries(): EmailEntries
    {
        $entries = Bootstrap::getObjectManager()->create(EmailEntries::class);
        self::assertInstanceOf(EmailEntries::class, $entries);

        return $entries;
    }
}
