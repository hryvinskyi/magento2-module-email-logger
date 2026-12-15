<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Ui\Component\Listing\Column;

use Hryvinskyi\EmailLogger\Model\Journal\ActivityPage;
use Hryvinskyi\EmailLogger\Ui\Component\Listing\Column\Actions;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A row of the Emails grid links to its activity's page only when the mail has an activity and the admin may open
 * activity pages; otherwise the link would lead nowhere or to "access denied"
 */
class ActionsTest extends TestCase
{
    /**
     * @return array<string, array{mixed, bool, string|null}>
     */
    public static function rows(): array
    {
        return [
            'a journaled mail, for an admin who may view activities' => [
                '42',
                true,
                'url:hryvinskyi_activitylog/activity/view?id=42',
            ],
            'a mail the journal never recorded' => [null, true, null],
            'a journaled mail, for an admin who may not view activities' => ['42', false, null],
        ];
    }

    /**
     * @dataProvider rows
     */
    #[DataProvider('rows')]
    public function testTheRowLinksToItsActivityOnlyWhenThatPageCanBeOpened(
        mixed $activityId,
        bool $mayViewActivities,
        ?string $link
    ): void {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $resource === 'Hryvinskyi_ActivityLog::view' && $mayViewActivities
        );
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static function (?string $route = null, ?array $params = null): string {
                return 'url:' . $route . '?' . http_build_query($params ?? []);
            }
        );
        $column = new Actions(
            $this->createStub(ContextInterface::class),
            $this->createStub(UiComponentFactory::class),
            new ActivityPage($url),
            $authorization,
            [],
            ['name' => 'actions']
        );

        $data = $column->prepareDataSource(['data' => ['items' => [
            ['log_entry_id' => '7', 'activity_id' => $activityId],
        ]]]);

        $rows = $data['data'] ?? null;
        self::assertIsArray($rows);
        $items = $rows['items'] ?? null;
        self::assertIsArray($items);
        self::assertIsArray($items[0] ?? null);
        $actions = $items[0]['actions'] ?? [];
        self::assertIsArray($actions);
        $view = $actions['view'] ?? null;
        self::assertSame($link, is_array($view) ? ($view['href'] ?? null) : null);
    }
}
