<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\Log;

use Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\AdminPageTestCase;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * Mass delete changes data, so a link or a prefetch that requests it by GET deletes nothing
 *
 * The parent class adds the access tests of the action, posted.
 */
#[DbIsolation(true)]
class MassDeleteByGetTest extends AdminPageTestCase
{
    private const MASS_DELETE = 'backend/hryvinskyi_email_log/log/massDelete';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_EmailLogger::delete';

    /**
     * @var string
     */
    protected $uri = self::MASS_DELETE;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    public function testAMassDeleteRequestedByGetRemovesNothing(): void
    {
        $entries = self::entries();
        [$entryId, $activityId] = $entries->journaled($entries->mail());

        $this->httpRequest()->setMethod(HttpRequest::METHOD_GET)->setParams([
            'namespace' => 'hryvinskyi_email_logger_log_listing',
            'selected' => [(string) $entryId],
        ]);
        $this->dispatch(self::MASS_DELETE);

        $this->assertSessionMessages(self::isEmpty(), MessageInterface::TYPE_SUCCESS);
        self::assertTrue(self::entryExists($entryId));
        self::assertTrue(self::activityExists($activityId));
    }
}
