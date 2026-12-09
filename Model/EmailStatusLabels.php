<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Api\EmailStatusLabelsInterface;
use Magento\Framework\Phrase;

/**
 * The words for each status of a logged mail
 */
class EmailStatusLabels implements EmailStatusLabelsInterface
{
    /**
     * @inheritDoc
     */
    public function label(EmailStatus $status): Phrase
    {
        return match ($status) {
            EmailStatus::Sent => __('Sent'),
            EmailStatus::Failed => __('Failed'),
            EmailStatus::NotSent => __('Not sent'),
        };
    }
}
