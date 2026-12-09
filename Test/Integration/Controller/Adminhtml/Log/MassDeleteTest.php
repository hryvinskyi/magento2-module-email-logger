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
 * Removing the entries selected in the grid, which removes their activities too
 *
 * The parent class adds the access tests of the action: allowed with "Delete email logs", refused without it.
 */
#[DbIsolation(true)]
class MassDeleteTest extends AdminPageTestCase
{
    private const LISTING = 'hryvinskyi_email_logger_log_listing';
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

    public function testTheSelectedEntriesAndTheirActivitiesAreRemovedAndOthersKept(): void
    {
        $entries = self::entries();
        [$first, $firstActivity] = $entries->journaled($entries->mail());
        [$second, $secondActivity] = $entries->journaled($entries->mail());
        [$kept, $keptActivity] = $entries->journaled($entries->mail());

        $this->post(self::MASS_DELETE, [
            'namespace' => self::LISTING,
            'selected' => [(string) $first, (string) $second],
        ]);

        $this->assertRedirect(self::stringContains('hryvinskyi_email_log/log/index'));
        $this->assertSessionMessages(
            self::equalTo(['2 email log(s) have been deleted.']),
            MessageInterface::TYPE_SUCCESS
        );
        self::assertFalse(self::entryExists($first));
        self::assertFalse(self::entryExists($second));
        self::assertFalse(self::activityExists($firstActivity));
        self::assertFalse(self::activityExists($secondActivity));
        self::assertTrue(self::entryExists($kept));
        self::assertTrue(self::activityExists($keptActivity));
    }

    public function testAnAdminWhoMayNotDeleteActivitiesRemovesNothing(): void
    {
        $entries = self::entries();
        [$entryId, $activityId] = $entries->journaled($entries->mail());
        $this->deny('Hryvinskyi_ActivityLog::delete');

        $this->post(self::MASS_DELETE, [
            'namespace' => self::LISTING,
            'selected' => [(string) $entryId],
        ]);

        $this->assertRedirect(self::stringContains('hryvinskyi_email_log/log/index'));
        $this->assertSessionMessages(
            self::equalTo([
                'No email log was deleted: deleting email logs also deletes their activities, '
                . 'which your role may not delete.',
            ]),
            MessageInterface::TYPE_ERROR
        );
        $this->assertSessionMessages(self::isEmpty(), MessageInterface::TYPE_SUCCESS);
        self::assertTrue(self::entryExists($entryId));
        self::assertTrue(self::activityExists($activityId));
    }
}
