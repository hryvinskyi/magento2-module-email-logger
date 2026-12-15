<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api;

use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterface;
use Hryvinskyi\EmailTransport\Exception\UnsupportedMessageException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;

/**
 * Sends a logged mail again, rebuilt from the log: its sender, recipients, subject, saved content and saved files
 *
 * The mail is sent through the store's transport from the store view it was first sent from, or from the default
 * store view when that one no longer exists, with that store view's settings as they are now. The log records it as
 * a new mail that resends the logged one; the logged one is left as it is. A file whose bytes were not saved is
 * missing from the new mail. Whatever holds mail back or sends it elsewhere applies to the new mail as to any other,
 * and the result says so.
 *
 * @api
 */
interface EmailResenderInterface
{
    /**
     * Resend the logged mail, to its own recipients or to one other address
     *
     * @param int $entryId The logged mail
     * @param string|null $recipient The one address to send it to in place of its To, Cc and Bcc; null for its own
     * @return ResendResultInterface Whether the new mail went to its recipients, was held back or went elsewhere, and
     *     the activity the log recorded it as
     * @throws NoSuchEntityException When the mail is not logged; nothing is sent
     * @throws StateException When its content was not saved; nothing is sent
     * @throws InputException When the address is not one a mail can be sent to; nothing is sent
     * @throws UnsupportedMessageException When the store cannot write the mail's body or recipients; its text says
     *     why, and nothing is sent
     * @throws MailException What the transport throws when it refuses the mail, unchanged
     */
    public function resend(int $entryId, ?string $recipient = null): ResendResultInterface;
}
