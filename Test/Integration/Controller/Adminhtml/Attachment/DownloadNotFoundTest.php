<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\Attachment;

use Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\AdminPageTestCase;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * A file whose bytes were not saved, or that is not logged, has nothing to download and is answered "not found"
 *
 * The parent class adds the access tests of the download for a file whose bytes were saved.
 */
#[DbIsolation(true)]
class DownloadNotFoundTest extends AdminPageTestCase
{
    private const DOWNLOAD = 'backend/hryvinskyi_email_log/attachment/download/id/%d';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_EmailLogger::content';

    /**
     * The id of the file whose bytes were saved
     *
     * @var int
     */
    private int $savedId = 0;

    /**
     * The id of the file that is only listed
     *
     * @var int
     */
    private int $listedId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $entries = self::entries();
        [$entryId] = $entries->journaled($entries->mail(attachments: [
            self::attachment('invoice-1001.pdf', '%PDF-1.4', 8),
            self::attachment('catalogue.zip', null, 30 * 1024 * 1024, 'application/zip'),
        ]));
        [$saved, $listed] = self::attachmentsOf($entryId);
        $this->savedId = $saved->getId();
        $this->listedId = $listed->getId();
        $this->uri = sprintf(self::DOWNLOAD, $this->savedId);
    }

    public function testAFileWhoseBytesWereNotSavedIsNotFound(): void
    {
        $this->download(sprintf(self::DOWNLOAD, $this->listedId));

        self::assertSame(404, $this->httpResponse()->getHttpResponseCode());
        self::assertNull($this->header('Content-Disposition'));
    }

    public function testAFileThatIsNotLoggedIsNotFound(): void
    {
        $this->download(sprintf(self::DOWNLOAD, $this->savedId + $this->listedId + 1000));

        self::assertSame(404, $this->httpResponse()->getHttpResponseCode());
        self::assertNull($this->header('Content-Disposition'));
    }
}
