<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

/**
 * The header a logged mail named an address in
 *
 * The values are stored in the log.
 *
 * @api
 */
enum AddressRole: string
{
    case From = 'from';
    case To = 'to';
    case Cc = 'cc';
    case Bcc = 'bcc';
    case ReplyTo = 'reply_to';

    /**
     * Whether an address named in this header is a recipient of the mail: true for To, Cc and Bcc only
     *
     * @return bool
     */
    public function isRecipient(): bool
    {
        return match ($this) {
            self::To, self::Cc, self::Bcc => true,
            self::From, self::ReplyTo => false,
        };
    }

    /**
     * Whether an address named in this header is a person the mail is about, so the logged mail is that person's data
     *
     * True for To, Cc, Bcc and Reply-To. A mail the store sends itself, such as a contact form, names the person who
     * wrote it as Reply-To and carries what they wrote. From is false: it is the store's own address.
     *
     * @return bool
     */
    public function namesAPerson(): bool
    {
        return match ($this) {
            self::To, self::Cc, self::Bcc, self::ReplyTo => true,
            self::From => false,
        };
    }
}
