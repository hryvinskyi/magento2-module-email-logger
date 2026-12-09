<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Magento\Framework\Phrase;

/**
 * The words people read for the status of a logged mail, wherever it is shown
 *
 * @api
 */
interface EmailStatusLabelsInterface
{
    /**
     * The words for one status
     *
     * @param EmailStatus $status
     * @return Phrase
     */
    public function label(EmailStatus $status): Phrase;
}
