<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

/**
 * Removes logged mails together with the activities they are journaled as, so the journal and the log never disagree
 *
 * @api
 */
interface EmailLogRemoverInterface
{
    /**
     * Remove the given logged mails and their activities; a mail without an activity is removed on its own
     *
     * Ids of mails that are not logged are ignored. No transaction is started: a caller that needs the removal to be
     * atomic with its own work runs it inside its transaction.
     *
     * @param list<int> $entryIds
     * @return int Number of logged mails removed
     */
    public function remove(array $entryIds): int;
}
