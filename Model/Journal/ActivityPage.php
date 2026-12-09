<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Journal;

use Magento\Framework\UrlInterface;

/**
 * Where the admin views an activity of the journal, the page that shows a logged mail
 */
class ActivityPage
{
    /**
     * Admin paths start with the route id, not the URL front name: the secret key in a URL is made from the route id
     */
    private const string ROUTE = 'hryvinskyi_activitylog/activity/view';

    /**
     * @param UrlInterface $urlBuilder
     */
    public function __construct(private readonly UrlInterface $urlBuilder)
    {
    }

    /**
     * The page of the activity
     *
     * @param int $activityId
     * @return string
     */
    public function url(int $activityId): string
    {
        return $this->urlBuilder->getUrl(self::ROUTE, ['id' => $activityId]);
    }
}
