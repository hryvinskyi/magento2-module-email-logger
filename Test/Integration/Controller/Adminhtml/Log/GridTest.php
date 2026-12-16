<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\Log;

use Hryvinskyi\ActivityLog\Test\Integration\Controller\Fixture\ActivityLogMenu;
use Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\AdminPageTestCase;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Laminas\Http\Headers;
use Magento\Backend\Block\Menu;
use Magento\Framework\App\CacheInterface;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * The Emails grid: who may open it, where the menus lead to it, and what its data carries
 *
 * The parent class adds the access tests of the grid page: allowed with "View email logs", refused without it.
 * Each test dispatches once: the test application serves a second dispatch of one test from the first one's state.
 */
#[DbIsolation(true)]
class GridTest extends AdminPageTestCase
{
    private const LOGS = 'Hryvinskyi_EmailLogger::logs';
    private const LISTING = 'hryvinskyi_email_logger_log_listing';
    private const GRID_PATH = '/hryvinskyi_email_log/log/index/';
    private const SEARCH_PATH = '/activitylog/activity/index/';

    /**
     * @var string
     */
    protected $resource = self::LOGS;

    /**
     * @var string
     */
    protected $uri = 'backend/hryvinskyi_email_log/log/index';

    public function testAnAdminWhoMayViewEmailLogsGetsTheGridAndFindsItInBothMenus(): void
    {
        $this->forgetRenderedMenus();

        $this->dispatch($this->uri);

        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
        self::assertStringContainsString(self::LISTING, $this->body());
        self::assertCount(
            1,
            $this->elements(sprintf(
                '//li[contains(@data-ui-id, "hryvinskyi-emaillogger-emails")]/a[contains(@href, "%s")]',
                self::GRID_PATH
            )),
            'the Magento menu leads to the grid'
        );
        $magentoEntry = $this->elements('//li[contains(@data-ui-id, "hryvinskyi-emaillogger-emails")]/a')[0];
        self::assertSame('Emails Grid', trim(preg_replace('/\s+/u', ' ', $magentoEntry->textContent) ?? ''));
        $menu = new ActivityLogMenu($this->body());
        $emails = $menu->entry('Emails');
        self::assertSame('Logs', $emails['heading']);
        self::assertStringContainsString(self::SEARCH_PATH, $emails['href']);
        self::assertStringContainsString(
            'channel=email',
            $emails['href'],
            'Emails opens the search on the email channel'
        );
        self::assertStringNotContainsString(self::GRID_PATH, $emails['href']);
        self::assertTrue($emails['icon'], 'Emails has an icon');
        $grid = $menu->entry('Emails grid');
        self::assertSame('Pages', $grid['heading']);
        self::assertStringContainsString(self::GRID_PATH, $grid['href']);
        self::assertTrue($grid['icon'], 'Emails grid has an icon');
        $settings = $menu->entry('Email logging');
        self::assertSame('Settings', $settings['heading']);
        self::assertStringContainsString('/system_config/edit/section/email_logger/', $settings['href']);
        self::assertTrue($settings['icon'], 'Email logging has an icon');
    }

    public function testAnAdminWhoMayNotViewEmailLogsLosesTheGridEntryInBothMenusButKeepsTheEmailSearch(): void
    {
        $this->deny(self::LOGS);
        $this->forgetRenderedMenus();

        $this->dispatch('backend/activitylog/dashboard/index');

        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
        self::assertCount(
            1,
            $this->elements('//*[@id="nav"]//li[contains(@data-ui-id, "hryvinskyi-activitylog-activity-log")]'),
            'the Magento menu holds the Activity Log'
        );
        self::assertSame(
            [],
            $this->elements(sprintf('//*[@id="nav"]//a[contains(@href, "%s")]', self::GRID_PATH))
        );
        $menu = new ActivityLogMenu($this->body());
        self::assertStringContainsString(
            '/system_config/edit/section/email_logger/',
            $menu->entry('Email logging')['href'],
            'the settings entry, which needs another permission, is still listed'
        );
        foreach ($menu->links() as $href) {
            self::assertStringNotContainsString(self::GRID_PATH, $href);
        }
        $emails = $menu->entry('Emails');
        self::assertStringContainsString(
            self::SEARCH_PATH,
            $emails['href'],
            'the search, gated by View Activity, stays'
        );
        self::assertStringContainsString('channel=email', $emails['href']);
    }

    public function testTheGridDataListsAnEntryWithItsFieldsAndItsActivityButNeverItsContent(): void
    {
        $entries = self::entries();
        [$entryId, $activityId] = $entries->journaled($entries->mail(
            storeId: 1,
            subject: 'Order #1001 confirmed',
            content: '<p>The body only content readers may see</p>',
            contentType: BodyType::Html,
            recipients: 'Jane Doe <jane@example.com>',
            cc: 'Ann Lee <ann@example.com>',
            bcc: 'Bob Roe <bob@example.com>'
        ));
        $this->httpRequest()->setHeaders(Headers::fromString('Accept: application/json'));
        $this->httpRequest()->setMethod('GET')->setParams([
            'namespace' => self::LISTING,
            'sorting' => ['field' => 'log_entry_id', 'direction' => 'desc'],
            'paging' => ['pageSize' => '20', 'current' => '1'],
        ]);

        $this->dispatch('backend/mui/index/render');

        $item = $this->gridItem($entryId);
        self::assertSame('Store <store@example.com>', $item['email_sender'] ?? null);
        self::assertSame('Jane Doe <jane@example.com>', $item['email_recipient'] ?? null);
        self::assertSame('Ann Lee <ann@example.com>', $item['email_cc'] ?? null);
        self::assertSame('Bob Roe <bob@example.com>', $item['email_bcc'] ?? null);
        self::assertSame('Order #1001 confirmed', $item['email_subject'] ?? null);
        self::assertSame('sent', $item['sending_status'] ?? null);
        self::assertIsString($item['store_id'] ?? null);
        self::assertStringContainsString('Default Store View', $item['store_id']);
        $actions = $item['actions'] ?? null;
        self::assertIsArray($actions);
        $view = $actions['view'] ?? null;
        self::assertIsArray($view);
        self::assertIsString($view['href'] ?? null);
        self::assertStringContainsString(sprintf('/activitylog/activity/view/id/%d/', $activityId), $view['href']);
        self::assertArrayNotHasKey('email_content', $item);
        self::assertStringNotContainsString('The body only content readers may see', $this->body());
    }

    /**
     * The row of one entry in the grid data the render answered with
     *
     * @param int $entryId
     * @return array<mixed>
     */
    private function gridItem(int $entryId): array
    {
        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
        $data = json_decode($this->body(), true);
        self::assertIsArray($data, 'The answer is not a JSON object: ' . $this->body());
        $items = $data['items'] ?? null;
        self::assertIsArray($items);
        foreach ($items as $item) {
            $id = is_array($item) ? ($item['log_entry_id'] ?? null) : null;
            if (is_array($item) && is_scalar($id) && (string) $id === (string) $entryId) {
                return $item;
            }
        }

        self::fail(sprintf('The grid data holds no row for entry %d.', $entryId));
    }

    /**
     * Drop the Magento menu this process has rendered, which is kept per admin user rather than per permission
     *
     * @return void
     */
    private function forgetRenderedMenus(): void
    {
        self::service(CacheInterface::class)->clean([Menu::CACHE_TAGS]);
    }
}
