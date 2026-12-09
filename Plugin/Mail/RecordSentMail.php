<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Plugin\Mail;

use Hryvinskyi\EmailLogger\Model\Recording\RecordedSending;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\TransportInterface;

/**
 * Logs every mail the store hands to a mail transport
 *
 * It runs around every other plugin of the transport, so it also sees a mail another plugin holds back or sends
 * itself. A transport whose message is not a mail message sends it unlogged.
 */
class RecordSentMail
{
    /**
     * @param RecordedSending $sending
     */
    public function __construct(private readonly RecordedSending $sending)
    {
    }

    /**
     * Send the transport's mail and log it
     *
     * @param TransportInterface $subject
     * @param \Closure $proceed
     * @return void
     * @throws \Throwable What the transport throws, unchanged
     */
    public function aroundSendMessage(TransportInterface $subject, \Closure $proceed): void
    {
        $message = $subject->getMessage();
        if (!$message instanceof EmailMessageInterface) {
            $proceed();

            return;
        }

        $this->sending->send($message, $proceed);
    }
}
