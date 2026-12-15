<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Controller\Adminhtml\Log;

use Hryvinskyi\EmailLogger\Api\EmailLogRemoverInterface;
use Hryvinskyi\EmailLogger\Model\ResourceModel\EmailLogEntry\Grid\CollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Psr\Log\LoggerInterface;

/**
 * Deletes the logged mails selected in the grid, with their activities
 *
 * Deleting a mail deletes the activity it is journaled as, so the admin also needs the activity log's permission to
 * delete activities. The selection is read as ids only: the mails' rows are never loaded.
 */
class MassDelete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailLogger::delete';
    private const ACTIVITY_DELETE_RESOURCE = 'Hryvinskyi_ActivityLog::delete';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param EmailLogRemoverInterface $remover
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly EmailLogRemoverInterface $remover,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Delete the selected mails and their activities, then go back to the grid
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/index');
        if (!$this->_authorization->isAllowed(self::ACTIVITY_DELETE_RESOURCE)) {
            $this->messageManager->addErrorMessage(__(
                'No email log was deleted: deleting email logs also deletes their activities, '
                . 'which your role may not delete.'
            )->render());

            return $redirect;
        }

        try {
            $ids = $this->filter->getCollection($this->collectionFactory->create())->getAllIds();
            $removed = $this->remover->remove(array_values(array_map(
                'intval',
                array_filter($ids, 'is_numeric')
            )));
            $this->messageManager->addSuccessMessage(__('%1 email log(s) have been deleted.', $removed)->render());
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error($exception);
            $this->messageManager->addErrorMessage(
                __('The email logs could not be deleted. The error is in the system log.')->render()
            );
        }

        return $redirect;
    }
}
