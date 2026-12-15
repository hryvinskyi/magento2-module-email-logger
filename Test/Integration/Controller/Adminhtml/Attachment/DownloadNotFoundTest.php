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
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * The id of the file whose bytes were saved
     *
     * @var int|null
     */
    private ?int $savedId = null;

    /**
     * The id of the file that is only listed
     *
     * @var int|null
     */
    private ?int $listedId = null;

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
        $this->uri = sprintf(self::DOWNLOAD, $this->savedId());
    }

    public function testAFileWhoseBytesWereNotSavedIsNotFound(): void
    {
        $this->download(sprintf(self::DOWNLOAD, $this->listedId()));

        self::assertSame(404, $this->httpResponse()->getHttpResponseCode());
        self::assertNull($this->header('Content-Disposition'));
    }

    public function testAFileThatIsNotLoggedIsNotFound(): void
    {
        $this->download(sprintf(self::DOWNLOAD, $this->savedId() + $this->listedId() + 1000));

        self::assertSame(404, $this->httpResponse()->getHttpResponseCode());
        self::assertNull($this->header('Content-Disposition'));
    }

    /**
     * The id of the file whose bytes were saved
     *
     * @return int
     */
    private function savedId(): int
    {
        return $this->savedId ?? self::fail('The file is saved before each test.');
    }

    /**
     * The id of the file that is only listed
     *
     * @return int
     */
    private function listedId(): int
    {
        return $this->listedId ?? self::fail('The file is listed before each test.');
    }
}
