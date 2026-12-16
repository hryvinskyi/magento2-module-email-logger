<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Layout;

use Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml\AdminPageTestCase;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * The email panel on the activity page of an "email" activity: the mail's details for an admin who may view email
 * logs, its content only for one who may also view message content, and only inside a sandboxed frame
 *
 * The parent class adds the access tests of the activity page, whose permission is the activity log's own.
 */
#[DbIsolation(true)]
class EmailPanelTest extends AdminPageTestCase
{
    private const PANEL = '//section[contains(concat(" ", normalize-space(@class), " "), " email-panel ")]';
    private const HOSTILE = '<script>alert(1)</script><img src=x onerror=alert(2)>';
    private const SUBJECT = 'Order #1001 confirmed';
    private const RESEND_FORM = self::PANEL . '//details//form[contains(@action, "/hryvinskyi_email_log/log/resend/")]';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_ActivityLog::view';

    /**
     * @var string
     */
    protected $uri = 'backend/activitylog/activity/view/id/1';

    public function testAnAdminWhoMayViewContentSeesTheDetailsAndTheContentInASandboxedFrame(): void
    {
        $activityId = $this->seedMail(self::HOSTILE);

        $this->view($activityId);

        $panel = $this->panel();
        self::assertStringContainsString(self::SUBJECT, $panel);
        self::assertStringContainsString('Jane Doe <jane@example.com>', $panel);
        self::assertStringContainsString('Ann Lee <ann@example.com>', $panel);
        $status = $this->elements(self::PANEL . '//tr[normalize-space(th) = "Status"]/td');
        self::assertCount(1, $status);
        self::assertSame('Sent', self::text($status[0]));
        $frames = $this->elements(self::PANEL . '//iframe');
        self::assertCount(1, $frames);
        self::assertTrue($frames[0]->hasAttribute('sandbox'), 'the frame is sandboxed');
        self::assertSame('', $frames[0]->getAttribute('sandbox'), 'the sandbox allows nothing');
        self::assertSame(self::HOSTILE, $frames[0]->getAttribute('srcdoc'));
        self::assertStringNotContainsString('<script>alert(1)', $this->body());
        self::assertStringNotContainsString('<img src=x onerror', $this->body());
    }

    public function testAnAdminWhoMayNotViewContentSeesTheDetailsAndFileNamesWithoutTheContent(): void
    {
        $activityId = $this->seedMail(
            '<p>Only content readers may see this</p>',
            [self::attachment('invoice-1001.pdf', '%PDF-1.4', 8)]
        );
        $this->deny('Hryvinskyi_EmailLogger::content');

        $this->view($activityId);

        $panel = $this->panel();
        self::assertStringContainsString(self::SUBJECT, $panel);
        self::assertStringContainsString('invoice-1001.pdf', $panel);
        self::assertSame([], $this->elements(self::PANEL . '//iframe'));
        self::assertSame([], $this->elements(self::PANEL . '//a[contains(@href, "/attachment/download/")]'));
        self::assertStringNotContainsString('Only content readers may see this', $this->body());
    }

    public function testAMailWhoseContentWasNotSavedSaysSoWithALinkToTheSettings(): void
    {
        $activityId = $this->seedMail(null);

        $this->view($activityId);

        self::assertStringContainsString(
            "This email's content was not saved. Saving is set in Email logging settings; content too large is never"
            . ' saved.',
            $this->panel()
        );
        self::assertCount(
            1,
            $this->elements(self::PANEL . '//a[contains(@href, "/system_config/edit/section/email_logger/")]')
        );
        self::assertSame([], $this->elements(self::PANEL . '//iframe'));
    }

    public function testTheFilesOfAMailAreListedAndOnlyTheSavedOnesCanBeDownloaded(): void
    {
        $entries = self::entries();
        [$entryId, $activityId] = $entries->journaled($entries->mail(subject: self::SUBJECT, attachments: [
            self::attachment('invoice-1001.pdf', str_repeat('x', 2048), 2048),
            self::attachment('catalogue.zip', null, 30 * 1024 * 1024, 'application/zip'),
        ]));
        [$saved, $listed] = self::attachmentsOf($entryId);

        $this->view($activityId);

        $panel = $this->panel();
        self::assertStringContainsString('invoice-1001.pdf', $panel);
        self::assertStringContainsString('application/pdf', $panel);
        self::assertStringContainsString('2.0 KB', $panel);
        self::assertStringContainsString('catalogue.zip', $panel);
        self::assertStringContainsString('30.0 MB', $panel);
        self::assertStringContainsString('not saved', $panel);
        self::assertCount(1, $this->elements(sprintf(
            '%s//a[contains(@href, "/attachment/download/id/%d/")]',
            self::PANEL,
            $saved->getId()
        )));
        self::assertSame([], $this->elements(sprintf(
            '%s//a[contains(@href, "/attachment/download/id/%d/")]',
            self::PANEL,
            $listed->getId()
        )));
    }

    public function testAnAdminWhoMayResendFindsTheFormBehindAClosedDisclosureWithAnAddressField(): void
    {
        $entries = self::entries();
        [$entryId, $activityId] = $entries->journaled(
            $entries->mail(subject: self::SUBJECT, content: '<p>Hello</p>', contentType: BodyType::Html)
        );

        $this->view($activityId);

        $disclosures = $this->elements(
            self::PANEL . '//details[.//form[contains(@action, "/hryvinskyi_email_log/log/resend/")]]'
        );
        self::assertCount(1, $disclosures);
        self::assertFalse($disclosures[0]->hasAttribute('open'), 'the form stays closed until it is opened');
        $summary = $this->elements(self::PANEL . '//details/summary');
        self::assertCount(1, $summary);
        self::assertSame('Resend this email…', self::text($summary[0]));
        $forms = $this->elements(self::RESEND_FORM);
        self::assertCount(1, $forms);
        self::assertSame('post', strtolower($forms[0]->getAttribute('method')));
        $entryField = $this->elements(self::RESEND_FORM . '//input[@type="hidden"][@name="entry_id"]');
        self::assertCount(1, $entryField);
        self::assertSame((string) $entryId, $entryField[0]->getAttribute('value'));
        $formKey = $this->elements(self::RESEND_FORM . '//input[@type="hidden"][@name="form_key"]');
        self::assertCount(1, $formKey);
        self::assertNotSame('', $formKey[0]->getAttribute('value'));
        self::assertCount(1, $this->elements(self::RESEND_FORM . '//input[@type="email"][@name="recipient"]'));
        $buttons = $this->elements(self::RESEND_FORM . '//button[@type="submit"]');
        self::assertCount(1, $buttons);
        self::assertSame('Resend', self::text($buttons[0]));
    }

    public function testAnAdminWhoMayResendButNotReadContentCanOnlyResendToTheOriginalRecipients(): void
    {
        $activityId = $this->seedMail('<p>Hello</p>');
        $this->deny('Hryvinskyi_EmailLogger::content');

        $this->view($activityId);

        self::assertCount(1, $this->elements(self::RESEND_FORM));
        self::assertSame([], $this->elements(self::RESEND_FORM . '//input[@name="recipient"]'));
    }

    public function testAnAdminWhoMayNotResendSeesNoResendForm(): void
    {
        $activityId = $this->seedMail('<p>Hello</p>');
        $this->deny('Hryvinskyi_EmailLogger::resend');

        $this->view($activityId);

        self::assertStringContainsString(self::SUBJECT, $this->panel());
        self::assertSame([], $this->elements(self::PANEL . '//form'));
        self::assertStringNotContainsString('Resend this email', $this->panel());
    }

    public function testAMailWhoseContentWasNotSavedSaysItCannotBeResent(): void
    {
        $activityId = $this->seedMail(null);

        $this->view($activityId);

        self::assertStringContainsString(
            'This email cannot be resent because its content was not saved.',
            $this->panel()
        );
        self::assertSame([], $this->elements(self::PANEL . '//form'));
    }

    public function testTheFilesThatWereNotSavedAreNamedNextToTheResendButton(): void
    {
        $activityId = $this->seedMail('<p>Hello</p>', [
            self::attachment('invoice-1001.pdf', '%PDF-1.4', 8),
            self::attachment('catalogue.zip', null, 30 * 1024 * 1024, 'application/zip'),
        ]);

        $this->view($activityId);

        $warnings = $this->elements(self::RESEND_FORM . '//*[contains(., "will be missing")][not(*)]');
        self::assertCount(1, $warnings);
        self::assertSame(
            'These attachments were not saved and will be missing: catalogue.zip',
            self::text($warnings[0])
        );
    }

    public function testAResentMailLinksToTheMailItResent(): void
    {
        $entries = self::entries();
        [$originalId, $originalActivityId] = $entries->journaled($entries->mail(subject: 'The original'));
        [, $resentActivityId] = $entries->journaled(
            $entries->mail(subject: self::SUBJECT, resentFromEntryId: $originalId)
        );

        $this->view($resentActivityId);

        self::assertCount(1, $this->elements(sprintf(
            '%s//tr[normalize-space(th) = "Resent From"]//a[contains(@href, "/activitylog/activity/view/id/%d/")]',
            self::PANEL,
            $originalActivityId
        )));
    }

    public function testAnAdminWhoMayNotViewEmailLogsSeesTheActivityWithoutThePanel(): void
    {
        $activityId = $this->seedMail('<p>Hello</p>');
        $this->deny('Hryvinskyi_EmailLogger::logs');

        $this->view($activityId);

        self::assertStringContainsString(sprintf('Activity #%d', $activityId), $this->body());
        self::assertStringNotContainsString(
            'No installed module records more about this channel.',
            $this->body(),
            'the email channel has its own panel, so the page leaves out the one for unknown channels'
        );
        self::assertSame([], $this->elements(self::PANEL));
        // The subject is the activity's own action, shown by the journal; the recipients are the logged mail's
        self::assertStringNotContainsString('jane@example.com', $this->body());
    }

    public function testAnActivityWhoseMailIsNoLongerLoggedSaysSo(): void
    {
        [$activityId] = self::entries()->activity();

        $this->view($activityId);

        self::assertStringContainsString('The email of this activity has been removed.', $this->panel());
    }

    /**
     * Store a sent mail with its activity
     *
     * @param string|null $html The saved content, or null when none was saved
     * @param list<\Hryvinskyi\EmailLogger\Model\Storage\NewAttachment> $attachments
     * @return int The activity id
     */
    private function seedMail(?string $html, array $attachments = []): int
    {
        $entries = self::entries();
        [, $activityId] = $entries->journaled($entries->mail(
            subject: self::SUBJECT,
            content: $html,
            contentType: $html === null ? null : BodyType::Html,
            recipients: 'Jane Doe <jane@example.com>',
            cc: 'Ann Lee <ann@example.com>',
            attachments: $attachments
        ));

        return $activityId;
    }

    /**
     * Open the activity page of an activity, which must be answered
     *
     * @param int $activityId
     * @return void
     */
    private function view(int $activityId): void
    {
        $this->dispatch(sprintf('backend/activitylog/activity/view/id/%d', $activityId));

        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());
    }

    /**
     * The text of the one email panel the page holds
     *
     * @return string
     */
    private function panel(): string
    {
        $panels = $this->elements(self::PANEL);
        self::assertCount(1, $panels, 'the page holds one email panel');

        return self::text($panels[0]);
    }
}
