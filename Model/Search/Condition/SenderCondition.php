<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Search\Condition;

use Hryvinskyi\ActivityLog\Api\Search\SearchConditionInterface;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\MailAddressQueryInterface;
use Magento\Framework\DB\Select;

/**
 * "from: <address>" — the emails sent from exactly that address, case aside: the address in their From header
 *
 * Only a caller whose role holds "View Email Logs" finds a mail this way: a signed-in admin, or an API token's admin
 * user or integration, with that permission. For any other caller, cron and the console included, the filter matches
 * nothing. The address column is indexed, so the filter narrows the whole range.
 */
class SenderCondition implements SearchConditionInterface
{
    public const KEY = 'from';

    /**
     * @param MailAddressQueryInterface $mailAddressQuery
     */
    public function __construct(
        private readonly MailAddressQueryInterface $mailAddressQuery
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getKey(): string
    {
        return self::KEY;
    }

    /**
     * @inheritDoc
     */
    public function isResidual(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function activityIds(string $value): ?Select
    {
        return $this->mailAddressQuery->exactly($value, [AddressRole::From]);
    }
}
