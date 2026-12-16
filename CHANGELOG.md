# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.1.1] - 2026-12-16

### Fixed
- An email logged by 1.x with a file, stored as its whole MIME body with a line of text before the first boundary (as
  Magento 2.4.7 and earlier write it), is read as a multipart body on upgrade: the entry keeps its HTML or text part
  and its files, not the raw MIME text.
- A resend to one other address that Magento refuses while it builds the email is reported as an address an email
  cannot be sent to, as any other refused address is. Nothing is sent, as before.
- The resend contract documents `UnsupportedMessageException` only for an email the store cannot rewrite; a refused
  address is always reported as `InputException`.
- Requires `magento/module-cron` and loads after `Magento_Cron`, whose schema the module's cron schedule uses.

## [2.1.0] - 2026-12-16

### Changed
- Runs on Magento 2.4.6 or later (`magento/framework` 103.0.6) and PHP 8.1 or later, on either mail library Magento
  builds its mail with: laminas-mail (2.4.7 and earlier) or Symfony Mime (2.4.8 and later).
- Requires `hryvinskyi/magento2-email-transport` `^1.1`. The module reads mail only through that module's reader, and
  a resend builds the new email through its rewrite port: recipients, subject, Reply-To, the saved content and the
  saved files, with an inline image still shown inside the content.
- A resend of an email no adapter of the email transport module can rewrite is refused with the port's reason, and
  nothing is sent.
- The admin notices of the resend and mass-delete actions are passed to the message manager as text; their wording
  is unchanged.

## [2.0.1] - 2026-12-09

### Added
- Composer suggests `hryvinskyi/magento2-email-diagnostics`, `hryvinskyi/magento2-email-guard` and
  `hryvinskyi/magento2-email-logger-gdpr`. None of them is required.

## [2.0.0] - 2026-12-09

### Breaking
- Requires Magento 2.4.8 or later (`magento/framework` 103.0.8, the first release whose mail is built on Symfony
  Mime) and PHP 8.3 – 8.5 with the sodium extension, which Magento requires as well.
- Requires `hryvinskyi/magento2-activity-log` ^1.4, `hryvinskyi/magento2-base` ^2.3 || ^3.0 and
  `hryvinskyi/magento2-email-transport` ^1.0, which reads the mail and carries the notes other transport plugins
  leave about it. Every logged email is an activity of the Activity Log's **Email** channel; while the Activity Log
  journal is switched off, nothing is recorded.
- `Api\ConfigInterface` takes `?int $storeId`, and its methods are renamed: `isEnabled()`, `logsFailures()`,
  `savesContent()`, `getSentRetentionDays()`, `getFailedRetentionDays()`; `savesAttachments()` and
  `getAttachmentMaxBytes()` are added.
- Every other `Api/` type of 1.1.0 is removed: `Data\LogInterface`,
  `Data\LogSearchResultsInterface`, `EmailLog\Status`, `EmailLogInterface`, `LogRepositoryInterface` and
  `LogHandlerInterface`. `LogHandlerInterface` has no replacement: nothing used it, and the changes a handler made
  never reached the saved entry.
- The Emails grid is under **System › Activity Log › Emails** instead of **Marketing › Communications › Email
  Logs**, behind permissions of its own (below).
- Retention runs with the Activity Log's nightly retention job; the cron job `hryvinskyi_email_logger_clear_logs` is
  removed.
- The settings moved from **Stores › Configuration › Advanced › System › Hryvinskyi Email Logger**
  (`system/hryvinskyi_email_log/*`) to their own section, **Stores › Configuration › Hryvinskyi Extensions ›
  Email Log** (`email_logger/general/*`, `email_logger/retention/*`). The upgrade copies the stored values and leaves
  the old rows in place, so code taken back to 1.1.0 still reads its settings; remove them once the upgrade is final.
- Emails logged by 1.x are journaled by the upgrade. While the Activity Log journal is switched off they are not:
  the new cron job `hryvinskyi_email_logger_journal_unlinked_entries` (every 15 minutes, at most 5,000 emails per
  run) journals each of them once the journal is on. A 1.x email stored as a whole multipart MIME body keeps only its
  first HTML part, or its first plain-text part, decoded; its attachments are not carried over, and a body without a
  text part keeps no content. A multipart body 1.x cut off at 64 KB keeps its first whole text part, HTML first,
  and no content when no text part is whole; the raw MIME body is never kept. Plain text that only starts with a line
  of dashes stays plain text. The upgrade journals each email in a transaction of its own, so it completes when
  the cron job journals some of the same emails at the same time, and no email is journaled twice.

### Added
- Published contracts: `Api\Data\EmailStatus` (sent, failed, not sent), `Api\Data\AddressRole` (with
  `isRecipient()`, true for To, Cc and Bcc, and `namesAPerson()`, true for To, Cc, Bcc and Reply-To),
  `Api\Data\EmailAddressInterface` (an address of the mail module with the header it was named in),
  `Api\Data\EmailLogEntryInterface`, `Api\EmailLogEntryRepositoryInterface`, `Api\RecipientEntriesInterface` (the
  emails that named an address as To, Cc, Bcc or Reply-To), `Api\EmailStatusLabelsInterface`,
  `Api\FileSizeFormatterInterface` (a file's size as the activity page shows it, such as "84.0 KB") and
  `Api\EmailLogRemoverInterface` (removes emails with their activities, including the activity another process
  linked an email to while it was being removed).
- Every address of an email is stored on its own row, in lower case, so the emails an address received can be found.
- Permissions under the Activity Log: **Email Logs** › **View Email Logs**, **View Message Content**,
  **Delete Emails from the Emails Grid**, which also needs the Activity Log's **Delete Activity**; **Email Log
  Settings** under Stores › Configuration. The Activity Log's **Delete Activity** also deletes the logged email of an
  Email activity, with its addresses and files.
- Attachments: every file a logged email carries is listed with its name, media type, disposition, Content-ID and
  size (`Api\Data\EmailAttachmentInterface`, `EmailLogEntryInterface::getAttachments()`), and its bytes are kept
  while **Save Attachments** is on and the file is at most **Largest Attachment to Save (MB)** (default 10, at most
  16) and twice its size plus 1 MB fits the database server's packet size (16 MB when it cannot be read), since
  escaping can double each byte. A
  file the mail carries as a stream that can be read only once is listed of unknown size
  (`EmailAttachmentInterface::getSize()` returns null; `FileSizeFormatterInterface::format(null)` says "size
  unknown") and not saved. The bytes are read only through
  `EmailLogEntryRepositoryInterface::getAttachmentContent()`; `getAttachment()` reads one file without them.
- Resending: **Resend Emails** permission, and a resend form on a logged email's activity page that sends the email
  again with its saved content and attachments, to its own recipients or, for a role that may view message content,
  to one other address (`Api\EmailResenderInterface`). The new email is logged with a link to the one it resent
  (`EmailLogEntryInterface::getResentFromEntryId()`). `resend()` returns `Api\Data\ResendResultInterface`: whether
  the email went to its recipients, was held back or was sent elsewhere (`Api\Data\ResendOutcome`), why, where it
  went, and the activity it was logged as; the admin is told the same. A failure other than the transport's is logged
  with its trace and shown as a neutral sentence.

### Changed
- An email's content is stored as MEDIUMTEXT, so a message larger than 64 KB is kept whole, and the type of the
  content (HTML or plain text, the mail module's `BodyType`) is stored with it. Content is not saved when twice its
  size plus 1 MB exceeds the database server's packet size, or when it is larger than 16 MB.
- The recipients, subject and content are logged as the mail was before it was sent, so a plugin that sends the mail
  to other recipients does not change what the log shows. A mail another plugin held back is logged as not sent with
  that plugin's reason; a mail it sent elsewhere is logged as sent, with where it went.
- The email log's full-text index no longer covers message content.
