<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;

/**
 * The logged mails that named a mailbox as a person
 *
 * A mail belongs to an address when the address was one of its To, Cc, Bcc or Reply-To addresses (the headers
 * `AddressRole::namesAPerson()` is true for), compared trimmed and in lower case; the sender never counts, as it is
 * the store's own address. Reply-To counts because a mail the store sends itself, such as a contact form, names the
 * person who wrote it there and carries what they wrote. A mail that named the address more than once is counted and
 * returned once.
 *
 * Every method takes the store views to leave out. With none, mails of every store view count. Otherwise a mail
 * recorded under one of the given store ids is left out, and every other one stays in, store 0 and store views that
 * no longer exist included: a caller limiting the search to one website passes the store ids of the other websites.
 *
 * @api
 */
interface RecipientEntriesInterface
{
    /**
     * How many logged mails named the address
     *
     * @param string $email
     * @param list<int> $excludedStoreIds
     * @return int
     */
    public function count(string $email, array $excludedStoreIds = []): int;

    /**
     * The ids of the logged mails that named the address
     *
     * @param string $email
     * @param list<int> $excludedStoreIds
     * @return list<int>
     */
    public function ids(string $email, array $excludedStoreIds = []): array;

    /**
     * The logged mails that named the address, newest first
     *
     * @param string $email
     * @param list<int> $excludedStoreIds
     * @return list<EmailLogEntryInterface>
     */
    public function find(string $email, array $excludedStoreIds = []): array;
}
