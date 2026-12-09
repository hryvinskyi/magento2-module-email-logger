<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\ViewModel;

use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Journal\ActivityPage;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Resending in the email panel: whether the admin may resend the mail and to which address, the files the new mail
 * would miss, and the logged mail a resent one came from
 *
 * Choosing another address sends the saved content to whoever reads it, so it is offered only to an admin who may
 * also view message content.
 */
class ResendPanel implements ArgumentInterface
{
    private const string RESEND_RESOURCE = 'Hryvinskyi_EmailLogger::resend';
    private const string CONTENT_RESOURCE = 'Hryvinskyi_EmailLogger::content';
    private const string RESEND_ROUTE = 'hryvinskyi_email_log/log/resend';

    /**
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param FormKey $formKey
     * @param EmailLogEntryRepositoryInterface $repository
     * @param ActivityPage $activityPage
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urlBuilder,
        private readonly FormKey $formKey,
        private readonly EmailLogEntryRepositoryInterface $repository,
        private readonly ActivityPage $activityPage
    ) {
    }

    /**
     * Whether the admin may resend logged mails
     *
     * @return bool
     */
    public function canResend(): bool
    {
        return $this->authorization->isAllowed(self::RESEND_RESOURCE);
    }

    /**
     * Whether the admin may send a logged mail to an address of their choice
     *
     * @return bool
     */
    public function canChooseRecipient(): bool
    {
        return $this->canResend() && $this->authorization->isAllowed(self::CONTENT_RESOURCE);
    }

    /**
     * Where the resend form is posted
     *
     * @return string
     */
    public function actionUrl(): string
    {
        return $this->urlBuilder->getUrl(self::RESEND_ROUTE);
    }

    /**
     * The key that proves the form was posted from the admin's own page
     *
     * @return string
     * @throws LocalizedException When no key can be made
     */
    public function formKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * The names of the files the mail carried whose bytes were not saved, so a resend cannot carry them
     *
     * @param EmailLogEntryInterface $entry
     * @return list<string>
     */
    public function missingFiles(EmailLogEntryInterface $entry): array
    {
        $names = [];
        foreach ($entry->getAttachments() as $attachment) {
            if (!$attachment->isSaved()) {
                $names[] = $attachment->getFileName();
            }
        }

        return $names;
    }

    /**
     * The logged mail the mail resent, while it is still logged with its activity
     *
     * Named by its subject, with where its page is.
     *
     * @param EmailLogEntryInterface $entry
     * @return array{label: string, url: string}|null
     */
    public function resentFrom(EmailLogEntryInterface $entry): ?array
    {
        $originalId = $entry->getResentFromEntryId();
        if ($originalId === null) {
            return null;
        }

        try {
            $original = $this->repository->get($originalId);
        } catch (LocalizedException) {
            return null;
        }

        $activityId = $original->getActivityId();

        return $activityId === null
            ? null
            : [
                'label' => $original->getSubject() !== '' ? $original->getSubject() : (string) __('The original email'),
                'url' => $this->activityPage->url($activityId),
            ];
    }
}
