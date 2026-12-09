<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

/**
 * How sending a logged mail ended
 *
 * The values are stored in the log: "sent" went out, "failed" was refused by the mail transport, "not_sent" was held
 * back because the store has email communications switched off.
 *
 * @api
 */
enum EmailStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    case NotSent = 'not_sent';
}
