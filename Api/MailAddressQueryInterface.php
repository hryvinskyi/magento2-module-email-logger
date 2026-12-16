<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Magento\Framework\DB\Select;

/**
 * The journal ids of logged mails found by an address they named, for a caller who may view the email log
 *
 * An address is personal data that the email log shows only with "View Email Logs", so for a caller without that
 * permission every query matches nothing: searching the journal never shows more than the caller may see. Who the
 * caller is depends on where the search runs. In the admin it is the signed-in admin's role. A REST, SOAP or GraphQL
 * request is answered for the role of its token's admin user or integration, so a token whose role holds "View Email
 * Logs" finds mails by address and any other token finds none. A cron job or a console command runs with no role and
 * finds no mail by its address.
 *
 * Each query selects one plain column, the log's activity id, from the log joined to its addresses, so the search can
 * tie it to the journal row it asks about. A mail that is not journaled yet has no activity and is never found.
 *
 * This is the module's own seam for its search conditions, not a published contract: its signature and the shape of
 * its select may change in a minor release.
 */
interface MailAddressQueryInterface
{
    /**
     * Mails that named exactly this address, case aside, in one of the given headers
     *
     * @param string $email
     * @param list<AddressRole> $roles
     * @return Select|null Null when the caller may not search addresses, or no address or header is given
     */
    public function exactly(string $email, array $roles): ?Select;

    /**
     * Mails that named an address holding this word, case aside, in any header; "%" and "_" are taken as typed
     *
     * @param string $word
     * @return Select|null Null when the caller may not search addresses or no word is given
     */
    public function containing(string $word): ?Select;
}
