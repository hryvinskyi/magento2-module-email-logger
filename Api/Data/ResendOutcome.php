<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

/**
 * What became of a resent mail once the store's transport took it; the values are stable
 *
 * @api
 */
enum ResendOutcome: string
{
    /**
     * The mail was handed to a mail server for its own recipients
     */
    case Sent = 'sent';

    /**
     * The mail was not handed to a mail server
     */
    case Held = 'held';

    /**
     * The mail was handed to a mail server for other addresses than its recipients
     */
    case Redirected = 'redirected';
}
