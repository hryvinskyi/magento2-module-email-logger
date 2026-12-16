<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Search\Condition;

use Hryvinskyi\ActivityLog\Api\Data\Search\SearchCriterionInterface;
use Hryvinskyi\ActivityLog\Api\Search\SearchConditionInterface;
use Hryvinskyi\EmailLogger\Api\MailAddressQueryInterface;
use Magento\Framework\DB\Select;

/**
 * A plain word found in an email's addresses: part of any address the mail named, in any header
 *
 * The word is matched as typed, case aside, "%" and "_" taken literally. Only a caller whose role holds "View Email
 * Logs" finds a mail this way: a signed-in admin, or an API token's admin user or integration, with that permission.
 * Any other caller, cron and the console included, still finds by a word what the journal itself holds (the subject
 * is the activity's action) but never an address. A part of an address is no indexed value, so the condition is
 * residual: it runs only among the newest candidates.
 */
class AddressTextCondition implements SearchConditionInterface
{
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
        return SearchCriterionInterface::TEXT_KEY;
    }

    /**
     * @inheritDoc
     */
    public function isResidual(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function activityIds(string $value): ?Select
    {
        return $this->mailAddressQuery->containing($value);
    }
}
