<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Plugin;

use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * A store view's settings keep mail out of the log: all of it while logging is off, and the mail the transport refused
 * while failure logging is off; the sender of the mail sees what it would see without the log
 */
#[DbIsolation(true)]
class SwitchedOffRecordingTest extends MailSendingTestCase
{
    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testARefusedMailIsNotLoggedWhileFailureLoggingIsOffAndTheSenderStillGetsTheException(): void
    {
        $refusal = $this->refusal();

        $thrown = $this->sendCatching($this->transport($this->mail(), $refusal));

        self::assertSame($refusal, $thrown);
        $this->assertNothingLogged();
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '0', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/log_failures', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('email_logger/general/save_content', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testNothingIsLoggedWhileLoggingIsOffForTheStoreView(): void
    {
        $mail = $this->mail();

        $this->transport($mail)->sendMessage();

        self::assertSame([$mail], $this->delivered());
        $this->assertNothingLogged();
    }
}
