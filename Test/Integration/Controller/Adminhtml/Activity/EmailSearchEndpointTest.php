<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\Activity;

use Hryvinskyi\ActivityLog\Model\Cache\Type\SearchCache;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\AdminPageTestCase;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Cache\StateInterface;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * The Activity Log's search page and its endpoints as they reach the email keys, as a signed-in admin
 *
 * The parent class runs its access tests on the search endpoint, which this module's address filters answer through.
 */
#[DbIsolation(true)]
class EmailSearchEndpointTest extends AdminPageTestCase
{
    private const SEARCH = 'backend/activitylog/activity/search';
    private const HOUR_MS = 3_600_000;

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_ActivityLog::view';

    /**
     * @var string
     */
    protected $uri = self::SEARCH;

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    public function testTheSearchPageSwitchesChangesOnlyOffForARecipientOrASenderFilter(): void
    {
        $this->dispatch('backend/activitylog/activity/index');

        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
        $scripts = $this->elements('//script[@type="application/json"][@data-role="search-config"]');
        self::assertCount(1, $scripts, 'The page prints the config of its search script once');
        $config = json_decode($scripts[0]->textContent, true);
        self::assertIsArray($config);
        $noChangeKeys = is_array($config['noChangeKeys'] ?? null) ? $config['noChangeKeys'] : [];

        self::assertContains('to', $noChangeKeys, 'an email records no changes, so a recipient filter needs them all');
        self::assertContains('from', $noChangeKeys, 'an email records no changes, so a sender filter needs them all');
    }

    public function testAnAdminWhoMayNotViewEmailLogsFindsNoMailByItsAddressButStillByItsSubject(): void
    {
        $entries = self::entries();
        [, $activityId] = $entries->journaled($entries->mail(
            addresses: [
                $entries->address(AddressRole::From, 'shop@example.com'),
                $entries->address(AddressRole::To, 'ann@example.com'),
            ],
            subject: 'Quarterly zqvx statement'
        ));
        self::assertContains($activityId, $this->search('to:ann@example.com'), 'Found by its address while allowed');
        $this->deny('Hryvinskyi_EmailLogger::logs');

        $searches = [
            'a recipient' => 'to:ann@example.com',
            'the sender' => 'from:shop@example.com',
            'part of an address' => 'text:ann@example',
            'a word of the subject' => 'text:zqvx',
        ];
        $found = [];
        foreach ($searches as $name => $chip) {
            $found[$name] = in_array($activityId, $this->search($chip), true);
        }

        self::assertSame(
            [
                'a recipient' => false,
                'the sender' => false,
                'part of an address' => false,
                'a word of the subject' => true,
            ],
            $found
        );
    }

    public function testTheSearchBarOffersTheRecipientAndSenderKeysAmongPeople(): void
    {
        $groups = $this->suggestedKeyGroups();

        self::assertSame('people', $groups['to'] ?? null);
        self::assertSame('people', $groups['from'] ?? null);
    }

    public function testAnAdminWhoMayNotViewEmailLogsIsNotOfferedTheRecipientOrSenderKey(): void
    {
        $this->deny('Hryvinskyi_EmailLogger::logs');

        $groups = $this->suggestedKeyGroups();

        self::assertArrayHasKey('channel', $groups, 'the keys of the journal itself are still offered');
        self::assertArrayNotHasKey('to', $groups);
        self::assertArrayNotHasKey('from', $groups);
    }

    /**
     * The suggestion group of every key the search bar offers, by key, as the suggest endpoint answers
     *
     * @return array<string, mixed>
     */
    private function suggestedKeyGroups(): array
    {
        $state = self::service(StateInterface::class);
        $cacheWasEnabled = $state->isEnabled(SearchCache::TYPE_IDENTIFIER);
        $state->setEnabled(SearchCache::TYPE_IDENTIFIER, false);
        try {
            $this->httpRequest()->setMethod('GET');
            $this->dispatch('backend/activitylog/activity/suggest');
            $body = $this->json();
        } finally {
            $state->setEnabled(SearchCache::TYPE_IDENTIFIER, $cacheWasEnabled);
        }

        $groups = [];
        foreach (is_array($body['keys'] ?? null) ? $body['keys'] : [] as $description) {
            if (is_array($description) && is_string($description['key'] ?? null)) {
                $groups[$description['key']] = $description['group'] ?? null;
            }
        }

        return $groups;
    }

    /**
     * The activity ids one search of the last hours finds, through the endpoint
     *
     * @param string $chip "key:value"
     * @return list<int>
     */
    private function search(string $chip): array
    {
        $this->resetRequest();
        // Every result carries a link to its page, and building an admin link with parameters switches the shared
        // URL model's secret key back on; the test's request URIs carry no key
        self::service(UrlInterface::class)->turnOffSecretKey();
        $nowMs = (int) floor(microtime(true) * 1000);
        $this->httpRequest()->setMethod('GET')->setParams([
            'from' => (string) ($nowMs - self::HOUR_MS),
            'to' => (string) ($nowMs + self::HOUR_MS),
            'c' => [$chip],
            'changes' => '0',
            'limit' => '200',
        ]);
        $this->dispatch(self::SEARCH);
        $events = $this->json()['events'] ?? null;
        self::assertIsArray($events, $chip);

        $ids = [];
        foreach ($events as $event) {
            self::assertIsArray($event);
            self::assertIsInt($event['id'] ?? null);
            $ids[] = $event['id'];
        }

        return $ids;
    }

    /**
     * The answer as JSON, after checking it succeeded
     *
     * @return array<mixed>
     */
    private function json(): array
    {
        self::assertSame(200, $this->httpResponse()->getHttpResponseCode(), $this->body());
        $body = json_decode($this->body(), true);
        self::assertIsArray($body);

        return $body;
    }
}
