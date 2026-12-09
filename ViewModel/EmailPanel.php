<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\ViewModel;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailStatusLabelsInterface;
use Hryvinskyi\EmailLogger\Api\FileSizeFormatterInterface;
use Hryvinskyi\EmailLogger\Model\Message\AddressDisplay;
use Hryvinskyi\EmailLogger\Model\Panel\ContentDocument;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\StoreRepositoryInterface;

/**
 * The email panel of the activity page: the logged mail of the activity, its files, and its content for an admin
 * who may read message content
 *
 * The content is read from the log only for such an admin, so a role without that permission never loads a body.
 */
class EmailPanel implements ArgumentInterface
{
    private const string CONTENT_RESOURCE = 'Hryvinskyi_EmailLogger::content';
    private const string SETTINGS_ROUTE = 'adminhtml/system_config/edit';
    private const string SETTINGS_SECTION = 'email_logger';
    private const string DOWNLOAD_ROUTE = 'hryvinskyi_email_log/attachment/download';

    /**
     * The logged mail of the activity, once looked up
     *
     * @var EmailLogEntryInterface|null
     */
    private ?EmailLogEntryInterface $entry = null;

    /**
     * Whether the mail has been looked up; it may be gone, so a null entry does not tell
     *
     * @var bool
     */
    private bool $entryLookedUp = false;

    /**
     * @param RequestInterface $request
     * @param EmailLogEntryRepositoryInterface $repository
     * @param EmailStatusLabelsInterface $statusLabels
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param StoreRepositoryInterface $storeRepository
     * @param TimezoneInterface $timezone
     * @param AddressDisplay $addressDisplay
     * @param ContentDocument $contentDocument
     * @param FileSizeFormatterInterface $fileSize
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly EmailLogEntryRepositoryInterface $repository,
        private readonly EmailStatusLabelsInterface $statusLabels,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urlBuilder,
        private readonly StoreRepositoryInterface $storeRepository,
        private readonly TimezoneInterface $timezone,
        private readonly AddressDisplay $addressDisplay,
        private readonly ContentDocument $contentDocument,
        private readonly FileSizeFormatterInterface $fileSize
    ) {
    }

    /**
     * The logged mail of the activity on the page, or null when it is no longer logged
     *
     * @return EmailLogEntryInterface|null
     */
    public function entry(): ?EmailLogEntryInterface
    {
        if ($this->entryLookedUp) {
            return $this->entry;
        }

        $this->entryLookedUp = true;
        $activityId = $this->request->getParam('id');
        $this->entry = is_numeric($activityId) ? $this->repository->getByActivityId((int) $activityId) : null;

        return $this->entry;
    }

    /**
     * The words for how sending the mail ended
     *
     * @param EmailLogEntryInterface $entry
     * @return string
     */
    public function status(EmailLogEntryInterface $entry): string
    {
        return (string) $this->statusLabels->label($entry->getStatus());
    }

    /**
     * The addresses the mail named under one header, shown as "Name <address>, …"; empty when there were none
     *
     * @param EmailLogEntryInterface $entry
     * @param AddressRole $role
     * @return string
     */
    public function addresses(EmailLogEntryInterface $entry, AddressRole $role): string
    {
        return $this->addressDisplay->format(array_values(array_filter(
            $entry->getAddresses(),
            static fn ($address): bool => $address->getRole() === $role
        )));
    }

    /**
     * The name of the store view the mail was sent from
     *
     * @param EmailLogEntryInterface $entry
     * @return string
     */
    public function storeView(EmailLogEntryInterface $entry): string
    {
        try {
            return (string) $this->storeRepository->getById($entry->getStoreId())->getName();
        } catch (NoSuchEntityException) {
            return (string) __('Store view %1, which no longer exists', $entry->getStoreId());
        }
    }

    /**
     * When the mail was sent, in the admin's time zone
     *
     * @param EmailLogEntryInterface $entry
     * @return string
     */
    public function sentAt(EmailLogEntryInterface $entry): string
    {
        return $this->timezone->formatDateTime(
            $entry->getSentAt() . ' UTC',
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::MEDIUM
        );
    }

    /**
     * Whether the admin may read the content and download the files of logged mails
     *
     * @return bool
     */
    public function canSeeContent(): bool
    {
        return $this->authorization->isAllowed(self::CONTENT_RESOURCE);
    }

    /**
     * The saved content as a document for the sandboxed frame; empty when none was saved or the admin may not read it
     *
     * @param EmailLogEntryInterface $entry
     * @return string
     */
    public function contentDocument(EmailLogEntryInterface $entry): string
    {
        $type = $entry->getContentType();
        if ($type === null || !$this->canSeeContent()) {
            return '';
        }

        $content = $this->repository->getContent($entry->getId());

        return $content === null ? '' : $this->contentDocument->of($content, $type);
    }

    /**
     * Where the settings of the email log are changed
     *
     * @return string
     */
    public function settingsUrl(): string
    {
        return $this->urlBuilder->getUrl(self::SETTINGS_ROUTE, ['section' => self::SETTINGS_SECTION]);
    }

    /**
     * The files the mail carried
     *
     * Each with its size as people read it and, when its bytes were saved and the admin may read content, where it is
     * downloaded.
     *
     * @param EmailLogEntryInterface $entry
     * @return list<array{name: string, type: string, size: string, saved: bool, url: string|null}>
     */
    public function attachments(EmailLogEntryInterface $entry): array
    {
        $canDownload = $this->canSeeContent();
        $files = [];
        foreach ($entry->getAttachments() as $attachment) {
            $files[] = [
                'name' => $attachment->getFileName(),
                'type' => $attachment->getContentType(),
                'size' => $this->fileSize->format($attachment->getSize()),
                'saved' => $attachment->isSaved(),
                'url' => $canDownload && $attachment->isSaved()
                    ? $this->urlBuilder->getUrl(self::DOWNLOAD_ROUTE, ['id' => $attachment->getId()])
                    : null,
            ];
        }

        return $files;
    }
}
