<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Controller\Adminhtml\Log;

use Hryvinskyi\EmailLogger\Api\Data\ResendOutcome;
use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailResenderInterface;
use Hryvinskyi\EmailLogger\Model\Journal\ActivityPage;
use Hryvinskyi\EmailTransport\Api\FailureReasonInterface;
use Hryvinskyi\EmailTransport\Exception\UnsupportedMessageException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;
use Magento\Framework\Message\MessageInterface;
use Psr\Log\LoggerInterface;

/**
 * Resends a logged mail, to its own recipients or to one other address, and goes back to its activity's page
 *
 * Sending the saved content to an address the admin picks shows that content to whoever reads that address, so it
 * also needs the permission to view message content.
 *
 * The admin is told what became of the mail: resent, held back with the reason, or sent to other addresses with the
 * reason, and whether the log recorded it. A refusal the transport gave is shown with its reasons, and a refusal of
 * the resend itself with its sentence, a mail the store cannot rewrite included; any other failure is logged with its
 * trace and shown as a neutral sentence, since its text is written for developers and may name the code or the
 * database.
 */
class Resend extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Hryvinskyi_EmailLogger::resend';
    public const RESENT_MESSAGE = 'hryvinskyiEmailLoggerResent';
    private const CONTENT_RESOURCE = 'Hryvinskyi_EmailLogger::content';

    /**
     * @param Context $context
     * @param EmailResenderInterface $resender
     * @param EmailLogEntryRepositoryInterface $repository
     * @param ActivityPage $activityPage
     * @param FailureReasonInterface $failureReason
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly EmailResenderInterface $resender,
        private readonly EmailLogEntryRepositoryInterface $repository,
        private readonly ActivityPage $activityPage,
        private readonly FailureReasonInterface $failureReason,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Resend the mail and tell the admin how it went
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $entryId = $this->getRequest()->getParam('entry_id');
        $entryId = is_numeric($entryId) ? (int) $entryId : 0;
        $recipient = $this->getRequest()->getParam('recipient');
        $recipient = is_string($recipient) && trim($recipient) !== '' ? trim($recipient) : null;

        if ($recipient !== null && !$this->_authorization->isAllowed(self::CONTENT_RESOURCE)) {
            $this->messageManager->addErrorMessage(__(
                'The email was not resent: sending it to another address needs the permission to view message '
                . 'content.'
            )->render());

            return $this->backTo($entryId);
        }

        try {
            $this->tell($this->resender->resend($entryId, $recipient));
        } catch (MailException $failure) {
            $this->messageManager->addErrorMessage(
                __('The email could not be resent: %1', $this->failureReason->describe($failure))->render()
            );
        } catch (NoSuchEntityException | StateException | InputException | UnsupportedMessageException $refusal) {
            $this->messageManager->addErrorMessage($refusal->getMessage());
        } catch (\Exception $failure) {
            $this->logger->error('The email could not be resent.', ['exception' => $failure]);
            $this->messageManager->addErrorMessage(
                __('The email could not be resent. The error is in the log.')->render()
            );
        }

        return $this->backTo($entryId);
    }

    /**
     * Tell the admin what became of the mail and whether the log recorded it
     *
     * A success when it went to its recipients, a warning otherwise, with a link to the activity the log recorded it
     * as, or the words that it was not logged.
     *
     * @param ResendResultInterface $result
     * @return void
     */
    private function tell(ResendResultInterface $result): void
    {
        $type = match ($result->getOutcome()) {
            ResendOutcome::Sent => MessageInterface::TYPE_SUCCESS,
            ResendOutcome::Held, ResendOutcome::Redirected => MessageInterface::TYPE_WARNING,
        };
        $sentence = $this->sentence($result);
        $activityId = $result->getActivityId();

        $this->messageManager->addMessage(
            $activityId === null
                ? $this->messageManager->createMessage($type)
                    ->setText($sentence . ' ' . __('It was not logged.'))
                : $this->messageManager->createMessage($type, self::RESENT_MESSAGE)
                    ->setData(['sentence' => $sentence, 'url' => $this->activityPage->url($activityId)])
        );
    }

    /**
     * What became of the mail, in words
     *
     * @param ResendResultInterface $result
     * @return string
     */
    private function sentence(ResendResultInterface $result): string
    {
        return (string) match ($result->getOutcome()) {
            ResendOutcome::Sent => __('The email was resent.'),
            ResendOutcome::Held => __('The email was not sent: %1', $result->getReason()),
            ResendOutcome::Redirected => __(
                'The email was sent to %1 instead of its recipients: %2',
                implode(', ', $result->getDeliveredTo()),
                $result->getReason()
            ),
        };
    }

    /**
     * Back to the activity page of the mail, or to the list of mails when it has none
     *
     * @param int $entryId
     * @return ResultInterface
     */
    private function backTo(int $entryId): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        try {
            $activityId = $this->repository->get($entryId)->getActivityId();
        } catch (LocalizedException) {
            $activityId = null;
        }

        return $activityId === null
            ? $redirect->setPath('*/*/index')
            : $redirect->setUrl($this->activityPage->url($activityId));
    }
}
