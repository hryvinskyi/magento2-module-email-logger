<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Controller\Adminhtml\Attachment;

use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Attachment\DownloadDisposition;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * A saved file of a logged mail, as a download of exactly the bytes that were sent
 *
 * The file is never shown on the admin's origin: whatever type the mail gave it, it is sent as opaque bytes to be
 * saved, which the browser may not sniff into a page, and which neither the browser nor a proxy keeps. A file whose
 * bytes were not saved, or that is not logged, is not found.
 */
class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailLogger::content';

    /**
     * @param Context $context
     * @param EmailLogEntryRepositoryInterface $repository
     * @param DownloadDisposition $disposition
     * @param RawFactory $rawFactory
     * @param ForwardFactory $forwardFactory
     */
    public function __construct(
        Context $context,
        private readonly EmailLogEntryRepositoryInterface $repository,
        private readonly DownloadDisposition $disposition,
        private readonly RawFactory $rawFactory,
        private readonly ForwardFactory $forwardFactory
    ) {
        parent::__construct($context);
    }

    /**
     * Send the file's saved bytes, or answer "not found"
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $id = $this->getRequest()->getParam('id');
        $attachmentId = is_numeric($id) ? (int) $id : 0;
        try {
            $attachment = $this->repository->getAttachment($attachmentId);
        } catch (NoSuchEntityException) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        $content = $attachment->isSaved() ? $this->repository->getAttachmentContent($attachmentId) : null;
        if ($content === null) {
            return $this->forwardFactory->create()->forward('noroute');
        }

        return $this->rawFactory->create()
            ->setHeader('Content-Type', 'application/octet-stream', true)
            ->setHeader('Content-Disposition', $this->disposition->header($attachment->getFileName()), true)
            ->setHeader('Content-Length', (string) strlen($content), true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Cache-Control', 'no-store, private', true)
            ->setHeader('Pragma', 'no-cache', true)
            ->setContents($content);
    }
}
