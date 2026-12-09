<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\Data\ResendResultInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailResenderInterface;
use Hryvinskyi\EmailTransport\Api\DeliveryNotesInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;
use Magento\Framework\Mail\TransportInterfaceFactory;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Resends a logged mail through the store's transport, so everything that watches the transport sees the new mail as
 * any other: the log records it, and whatever holds mail back or sends it elsewhere applies to it
 *
 * The mail is sent inside the frontend of the store view it was first sent from, or of the default store view when
 * that one no longer exists: an admin request runs in the admin store, whose settings would decide whether the mail
 * is logged, how it is sent and which store view its new entry names. The caller's own store view is given back
 * whatever the transport does.
 *
 * What became of the mail is read from the notes the transport's plugins left on it once the transport returns.
 */
class EmailResender implements EmailResenderInterface
{
    /**
     * @param EmailLogEntryRepositoryInterface $repository
     * @param MessageRebuilder $rebuilder
     * @param ResendMarks $resendMarks
     * @param TransportInterfaceFactory $transports
     * @param Emulation $emulation
     * @param StoreManagerInterface $storeManager
     * @param DeliveryNotesInterface $deliveryNotes
     * @param ResendResults $results
     */
    public function __construct(
        private readonly EmailLogEntryRepositoryInterface $repository,
        private readonly MessageRebuilder $rebuilder,
        private readonly ResendMarks $resendMarks,
        private readonly TransportInterfaceFactory $transports,
        private readonly Emulation $emulation,
        private readonly StoreManagerInterface $storeManager,
        private readonly DeliveryNotesInterface $deliveryNotes,
        private readonly ResendResults $results
    ) {
    }

    /**
     * @inheritDoc
     */
    public function resend(int $entryId, ?string $recipient = null): ResendResultInterface
    {
        $entry = $this->repository->get($entryId);
        $content = $this->repository->getContent($entryId);
        $type = $entry->getContentType();
        if ($content === null || $type === null) {
            throw new StateException(__('This email cannot be resent because its content was not saved.'));
        }

        try {
            $message = $this->rebuilder->rebuild($entry, $content, $type, $this->savedFiles($entry), $recipient);
        } catch (UnusableAddressException $refusal) {
            throw new InputException(
                __('"%1" is not an email address a mail can be sent to.', $refusal->getAddress()),
                $refusal
            );
        }

        $this->resendMarks->mark($message, $entryId);
        $this->emulation->startEnvironmentEmulation($this->storeViewOf($entry), Area::AREA_FRONTEND, true);
        try {
            $this->transports->create(['message' => $message])->sendMessage();
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }

        return $this->results->of($this->deliveryNotes->of($message), $this->resendMarks->activityOf($message));
    }

    /**
     * The bytes of every file of the mail that were saved, by the file's id
     *
     * @param EmailLogEntryInterface $entry
     * @return array<int, string>
     */
    private function savedFiles(EmailLogEntryInterface $entry): array
    {
        $files = [];
        foreach ($entry->getAttachments() as $attachment) {
            $bytes = $attachment->isSaved() ? $this->repository->getAttachmentContent($attachment->getId()) : null;
            if ($bytes !== null) {
                $files[$attachment->getId()] = $bytes;
            }
        }

        return $files;
    }

    /**
     * The store view to send the mail from: the one it was first sent from, or the default one when that is gone
     *
     * @param EmailLogEntryInterface $entry
     * @return int
     */
    private function storeViewOf(EmailLogEntryInterface $entry): int
    {
        try {
            return (int) $this->storeManager->getStore($entry->getStoreId())->getId();
        } catch (NoSuchEntityException) {
            return (int) $this->storeManager->getDefaultStoreView()?->getId();
        }
    }
}
