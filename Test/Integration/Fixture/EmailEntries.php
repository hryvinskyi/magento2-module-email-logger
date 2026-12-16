<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Fixture;

use Hryvinskyi\ActivityLog\Api\ActivityBuilderInterface;
use Hryvinskyi\ActivityLog\Api\ActivityRecorderInterface;
use Hryvinskyi\ActivityLog\Api\Data\Outcome;
use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Model\Journal\EmailActivityTerms;
use Hryvinskyi\EmailLogger\Model\Journal\EmailChannel;
use Hryvinskyi\EmailLogger\Model\Storage\EntryWriter;
use Hryvinskyi\EmailLogger\Model\Storage\NewAttachment;
use Hryvinskyi\EmailLogger\Model\Storage\NewEntry;
use Hryvinskyi\EmailLogger\Model\Storage\NewEntryFactory;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;

/**
 * Stores logged mails the way the recorder leaves them: an activity of the "email" channel in the journal and the
 * mail's entry linked to it, or an entry with no activity, as the journal leaves it while it is switched off
 *
 * A journaled mail's activity is described as the recorder describes it: the subject is its action and the mail's
 * status decides its outcome.
 */
class EmailEntries
{
    /**
     * @param ActivityBuilderInterface $activityBuilder
     * @param ActivityRecorderInterface $activityRecorder
     * @param EntryWriter $entryWriter
     * @param NewEntryFactory $newEntryFactory
     * @param EmailAddressInterfaceFactory $addressFactory
     * @param MailAddressInterfaceFactory $mailAddressFactory
     * @param EmailActivityTerms $activityTerms
     */
    public function __construct(
        private readonly ActivityBuilderInterface $activityBuilder,
        private readonly ActivityRecorderInterface $activityRecorder,
        private readonly EntryWriter $entryWriter,
        private readonly NewEntryFactory $newEntryFactory,
        private readonly EmailAddressInterfaceFactory $addressFactory,
        private readonly MailAddressInterfaceFactory $mailAddressFactory,
        private readonly EmailActivityTerms $activityTerms
    ) {
    }

    /**
     * One address of a mail
     *
     * @param AddressRole $role
     * @param string $email
     * @param string|null $name
     * @return EmailAddressInterface
     */
    public function address(AddressRole $role, string $email, ?string $name = null): EmailAddressInterface
    {
        return $this->addressFactory->create([
            'role' => $role,
            'address' => $this->mailAddressFactory->create(['email' => $email, 'name' => $name]),
        ]);
    }

    /**
     * A mail to be stored; the display strings are given as they would be shown
     *
     * @param list<EmailAddressInterface> $addresses
     * @param int $storeId
     * @param string $sentAt
     * @param string $subject
     * @param string|null $content
     * @param BodyType|null $contentType
     * @param EmailStatus $status
     * @param string|null $statusMessage
     * @param string $recipients
     * @param string $cc
     * @param string $bcc
     * @param list<NewAttachment> $attachments
     * @param int|null $resentFromEntryId The logged mail this one resent
     * @return NewEntry
     */
    public function mail(
        array $addresses = [],
        int $storeId = 1,
        string $sentAt = '2026-01-01 10:00:00',
        string $subject = 'Your order',
        ?string $content = null,
        ?BodyType $contentType = null,
        EmailStatus $status = EmailStatus::Sent,
        ?string $statusMessage = null,
        string $recipients = 'Jane Doe <jane@example.com>',
        string $cc = '',
        string $bcc = '',
        array $attachments = [],
        ?int $resentFromEntryId = null
    ): NewEntry {
        return $this->newEntryFactory->create([
            'sender' => 'Store <store@example.com>',
            'recipients' => $recipients,
            'cc' => $cc,
            'bcc' => $bcc,
            'subject' => $subject,
            'content' => $content,
            'storeId' => $storeId,
            'status' => $status,
            'statusMessage' => $statusMessage,
            'sentAt' => $sentAt,
            'addresses' => $addresses,
            'attachments' => $attachments,
            'contentType' => $contentType,
            'resentFromEntryId' => $resentFromEntryId,
        ]);
    }

    /**
     * Record an activity of the "email" channel
     *
     * @param string $action
     * @param Outcome $outcome
     * @return array{int, string} The activity id and its correlation id
     * @throws \RuntimeException When the journal records nothing
     */
    public function activity(string $action = 'Your order', Outcome $outcome = Outcome::Success): array
    {
        $activity = $this->activityBuilder->build(EmailChannel::CODE, $action, $outcome);
        $activityId = $this->activityRecorder->record($activity);
        if ($activityId === null) {
            throw new \RuntimeException('The journal recorded no activity for the seeded mail.');
        }

        return [$activityId, $activity->getCorrelationId()];
    }

    /**
     * Store a mail with its activity, whose action is the mail's subject and whose outcome follows its status
     *
     * @param NewEntry $mail
     * @return array{int, int} The entry id and its activity id
     */
    public function journaled(NewEntry $mail): array
    {
        [$activityId, $correlationId] = $this->activity(
            $this->activityTerms->action($mail->subject),
            $this->activityTerms->outcome($mail->status)
        );

        return [$this->entryWriter->add($mail, $activityId, $correlationId), $activityId];
    }

    /**
     * Store a mail without an activity
     *
     * @param NewEntry $mail
     * @return int The entry id
     */
    public function unjournaled(NewEntry $mail): int
    {
        return $this->entryWriter->add($mail, null, null);
    }
}
