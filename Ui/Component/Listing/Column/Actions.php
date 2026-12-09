<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Ui\Component\Listing\Column;

use Hryvinskyi\EmailLogger\Model\Journal\ActivityPage;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Row actions of the Emails grid: the mail's detail is the page of its activity
 *
 * The link is given only to a mail the journal recorded, and only to an admin who may open activity pages; otherwise
 * it would lead nowhere or to "access denied".
 */
class Actions extends Column
{
    private const string ACTIVITY_VIEW_RESOURCE = 'Hryvinskyi_ActivityLog::view';

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param ActivityPage $activityPage
     * @param AuthorizationInterface $authorization
     * @param array<string,mixed> $components
     * @param array<string,mixed> $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly ActivityPage $activityPage,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Add the link to the activity page to each row that has one
     *
     * @param array<string,mixed> $dataSource
     * @return array<string,mixed>
     */
    public function prepareDataSource(array $dataSource): array
    {
        $data = $dataSource['data'] ?? null;
        $items = is_array($data) ? ($data['items'] ?? null) : null;
        if (!is_array($data) || !is_array($items) || !$this->authorization->isAllowed(self::ACTIVITY_VIEW_RESOURCE)) {
            return $dataSource;
        }

        $name = (string) $this->getName();
        foreach ($items as $index => $item) {
            $activityId = is_array($item) ? ($item['activity_id'] ?? null) : null;
            if (!is_array($item) || !is_numeric($activityId)) {
                continue;
            }

            $item[$name] = [
                'view' => [
                    'href' => $this->activityPage->url((int) $activityId),
                    'label' => __('View'),
                ],
            ];
            $items[$index] = $item;
        }

        $data['items'] = $items;
        $dataSource['data'] = $data;

        return $dataSource;
    }
}
