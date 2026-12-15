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
 * A saved file of a logged mail is downloaded as a file, exactly as it was sent, and never shown on the admin origin
 *
 * The parent class adds the access tests of the download: allowed with "View message content", refused without it.
 */
#[DbIsolation(true)]
class DownloadTest extends AdminPageTestCase
{
    private const DOWNLOAD = 'backend/hryvinskyi_email_log/attachment/download/id/%d';
    private const PDF = "%PDF-1.4\n\x00\x01\xfe\xff binary bytes\n%%EOF";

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

    protected function setUp(): void
    {
        parent::setUp();

        $entries = self::entries();
        [$entryId] = $entries->journaled($entries->mail(attachments: [
            self::attachment('invoice-1001.pdf', self::PDF, strlen(self::PDF)),
        ]));
        [$saved] = self::attachmentsOf($entryId);
        $this->savedId = $saved->getId();
        $this->uri = sprintf(self::DOWNLOAD, $this->savedId());
    }

    public function testAnAdminWhoMayViewContentDownloadsTheSavedBytesAsAFile(): void
    {
        $body = $this->download(sprintf(self::DOWNLOAD, $this->savedId()));

        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
        self::assertSame(self::PDF, $body);
        self::assertSame('application/octet-stream', $this->header('Content-Type'));
        self::assertSame(
            'attachment; filename="invoice-1001.pdf"; filename*=UTF-8\'\'invoice-1001.pdf',
            $this->header('Content-Disposition')
        );
        self::assertSame('nosniff', $this->header('X-Content-Type-Options'));
        self::assertSame((string) strlen(self::PDF), $this->header('Content-Length'));
        self::assertStringContainsString('no-store', (string) $this->header('Cache-Control'));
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
}
