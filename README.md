# Email Logger for Magento 2

Logs every email the store sends as an activity of the Activity Log, with its recipients, content and outcome.

## Requirements
- Magento Open Source or Adobe Commerce 2.4.6 or later (`magento/framework` 103.0.6). The module reads and resends
  mail through the email transport module, so it works with the laminas-mail of Magento 2.4.7 and earlier and the
  Symfony Mime of 2.4.8 and later.
- PHP 8.1 or later, with the sodium extension (Magento requires it too).
- `hryvinskyi/magento2-base` `^2.3 || ^3.0`.
- `hryvinskyi/magento2-activity-log` `^1.6`. Each logged email is an activity of the Activity Log's **Email**
  channel. While the Activity Log journal is switched off, no email is recorded.
- `hryvinskyi/magento2-email-transport` `^1.1`. It reads and rewrites the mail, and it carries what other plugins on the mail
  transport decided about a mail (held back, or sent to other recipients) to the log.

## Installation
Install and enable the Activity Log first, as its own installation describes: Magento refuses to enable a module while
any module in its chain of requirements is disabled. Then run from the Magento root:

```
composer require hryvinskyi/magento2-module-email-logger:"^2.2"
bin/magento module:enable Hryvinskyi_Base Hryvinskyi_EmailTransport Hryvinskyi_EmailLogger
bin/magento setup:upgrade
bin/magento setup:di:compile  # production mode only
bin/magento setup:static-content:deploy -f  # production mode only
bin/magento cache:flush
```

`module:enable` names the other modules this one requires as well. The emails are reached from two menus:
- Magento's admin menu lists the Emails grid as **System › Activity Log › Emails Grid**, for a role with **View
  Email Logs**.
- The Activity Log's own menu, on its pages, has **Emails** in its **Logs** group, which opens the Activity Log
  search on the email channel with **Changes only** off, for a role with **View Activity**. The same menu lists the
  grid as **Emails grid** in its **Pages** group, for a role with **View Email Logs**.

Each logged email opens on its activity page.

## Configuration
**Stores › Configuration › Hryvinskyi Extensions › Email Log**. Every setting can differ per store view.

| Setting | Default | What it does |
|---|---|---|
| Log Emails | No | Records the emails sent from the store view. |
| Log Failed Emails | Yes | Also records emails the mail server refused, with the reason. |
| Save Email Content | Yes | Keeps the message itself, for roles allowed to view message content. |
| Save Attachments | Yes | Keeps the files attached to each email, such as invoice PDFs, while email content is saved too. |
| Largest Attachment to Save (MB) | 10 | Larger files are listed with their name, type and size but not saved. At most 16. |
| Keep Sent Emails For (Days) | 30 | Removes sent emails, and emails held back, older than this every night. 0 keeps them. |
| Keep Failed Emails For (Days) | 90 | Removes failed emails older than this every night. 0 keeps them. |

**Save Email Content** keeps whatever the store mails, and that includes secrets: password-reset links for customers
and for admin users, and download links. Any admin whose role has **View Message Content** can read them, and an
admin-user password-reset link opens another admin's account. Give that permission only to roles that may see this,
or switch content saving off.

**Save Attachments** stores every file a logged email carries: invoices, credit memos, shipment documents. They hold
personal data, and they are read only by roles allowed to view message content. They also make the log large: each
order can add several files of up to the size limit, kept as long as the retention days keep the email. Lower the
size limit, shorten the retention, or switch attachment saving off when the database grows too fast.

The database adapter writes each NUL, quote, backslash, carriage return, line feed and Ctrl-Z byte into the statement
as two bytes, so a file or a message's content counts at twice its size. A file is not saved, and neither is the
content, when twice its size plus 1 MB is larger than the database server's `max_allowed_packet`, so that storing it
can never break the connection the store sends its mail through. When `max_allowed_packet` cannot be read, 16 MB is
assumed. Content larger than 16 MB is never saved either. An
email whose content was not saved for its size is logged like one sent while content saving was off.

A file the email carries as a stream that can be read only once (a pipe, a remote file) is listed with its name, type
and disposition, of unknown size and not saved: reading it would leave the transport nothing to send.

## Finding an email in the Activity Log
Every logged email is an activity of the **Email** channel, so the Activity Log's search finds it: **System ›
Activity Log › All Activity** in Magento's admin menu, or **Emails** in the Activity Log's own menu, which opens the
search on the email channel. The search knows these filters for emails:

| Filter | Finds |
|---|---|
| `to: ann@example.com` (**Recipient**) | The emails that went to exactly this address, in To, Cc or Bcc. An address only in Reply-To or From is no recipient. Capitals do not matter. |
| `from: shop@example.com` (**Sender**) | The emails sent from exactly this address, the one in their From header. Capitals do not matter. |
| a plain word, such as `example.org` | Besides what the Activity Log itself searches (an email's subject is its activity's action), the emails that named an address holding the word, in any header. |

For a role with **View Email Logs**, the search bar lists **Recipient** and **Sender** among the people filters, and
the Filters panel has a box for each. While a `to:` or `from:` filter is in the search, **Changes only** is off: an email records no changes. With
the log empty, the page offers the example **Emails that failed this week** (`channel: email`, `outcome: failure`,
the last 7 days).

Only a role with **View Email Logs** finds an email by its address (see *Permissions*).

## Resending
An admin whose role has **Resend Emails** finds **Resend this email…** under a logged email on its activity page.
It sends the email again to the same From, To, Cc, Bcc and Reply-To addresses, with the same subject, the saved
content and the saved attachments. The log records the new email as an email of its own, whose page links to the
email it resent; the logged one is not changed.

- Only an email whose content was saved can be resent.
- An attachment whose bytes were not saved is missing from the new email. The form names such files before it is
  sent.
- The email is sent from the store view it was first sent from, or from the default store view when that store view
  no longer exists, with that store view's settings and sender identities as they are now, not as they were on the
  day of the first send.
- A role that also has **View Message Content** can send the email to one other address instead. It then goes to
  that address alone, with no Cc and no Bcc.
- Whatever holds email back or sends it elsewhere (Disable Email Communications, another module on the mail
  transport) applies to the new email too. The admin is told what happened: **The email was resent.** when it went
  to its recipients; a warning **The email was not sent:** with the reason when it was held back; a warning naming
  the addresses it went to instead, with the reason, when it was sent elsewhere. Each notice links to the new email's
  log, or says the email was not logged.
- An email the store cannot rewrite (one built in a way no adapter of the email transport module knows) is not
  resent: the admin sees **This email cannot be rewritten: no adapter knows how it is built.**
- A failure the transport reports is shown with the mail server's answer. Any other failure is written with its trace
  to `var/log/exception.log`, and the admin sees **The email could not be resent. The error is in the log.**
- Other modules resend through `Api\EmailResenderInterface::resend()`. It returns an `Api\Data\ResendResultInterface`:
  the outcome (`Api\Data\ResendOutcome`: sent, held or redirected), the reason, the addresses a redirected email went
  to, and the activity the new email was recorded as, or null when it was not logged.

## For other modules
Another module reads and removes logged emails through these published contracts in `Api/` (marked `@api`).
`MailAddressQueryInterface` is not one of them: it serves the module's own search conditions and may change in a
minor release.
- `RecipientEntriesInterface` finds the emails that named an address as a person, optionally leaving out the emails
  of some store views. `AddressRole::namesAPerson()` says which headers those are: To, Cc, Bcc and Reply-To. Reply-To
  counts because a mail the store sends itself, such as the Contact Us form, names the person who wrote it there and
  carries what they wrote; From is the store's own address. `AddressRole::isRecipient()` says which headers make an
  address a recipient of the mail: To, Cc and Bcc.
- `EmailLogEntryRepositoryInterface` reads one email, its saved content and its files.
- `EmailLogRemoverInterface` removes emails together with their activities, including the activity another process
  linked an email to while it was being removed.
- `EmailStatusLabelsInterface` and `FileSizeFormatterInterface` give the words the activity page shows for an email's
  status and a file's size, so another module shows them the same way.

## Permissions
Under **System › Permissions › User Roles**:
- **System › Activity Log › Email Logs** › **View Email Logs** (`Hryvinskyi_EmailLogger::logs`), **View Message
  Content** (`Hryvinskyi_EmailLogger::content`), **Resend Emails** (`Hryvinskyi_EmailLogger::resend`), **Delete
  Emails from the Emails Grid** (`Hryvinskyi_EmailLogger::delete`);
- **Stores › Settings › Configuration › Email Log Settings** (`Hryvinskyi_EmailLogger::config`) for the settings
  section.

An email opens on its activity page, so the grid's **View** link and the resend form also need the Activity Log's
**View Activity**.

The Activity Log's search finds an email by its address (`to:`, `from:`, or part of an address as a plain word) only
for a role with **View Email Logs**. A role with **View Activity** alone still finds the email by its subject, but
never by an address, and the search bar and the Filters panel do not offer it the **Recipient** and **Sender**
filters. Outside the admin the role is the caller's: a REST, SOAP or GraphQL request that runs the Activity Log's
search finds emails by address only when the role of its token's admin user or integration holds **View Email
Logs**. A cron job or a console command runs with no role and finds no email by its address.

An address typed into a `to:` or `from:` filter is part of the search: it is in the search page's address (URL) and
in the `activity_search` parameter the Activity Log's grid, its CSV export and its mass delete send. When the store
journals admin requests and that journal records page views or mass deletes, the address is kept with the request,
and any role allowed to read that journal can see it there, with or without **View Email Logs**.

Two permissions delete a logged email:
- **Delete Emails from the Emails Grid** governs the delete action of the Emails grid. It removes the selected emails
  together with their activities, so it also needs the Activity Log's **Delete Activity**. Without it, nothing is
  deleted and the admin is told **No email log was deleted: deleting email logs also deletes their activities, which
  your role may not delete.**
- The Activity Log's **Delete Activity** deletes an activity and everything the activity records. For an activity of
  the Email channel that is the logged email, its addresses and its saved files, which the database removes with the
  activity. A role that may delete activities can therefore delete logged emails without **Delete Emails from the
  Emails Grid**.

## Upgrading from 1.x
- The grid moves from **Marketing › Communications › Email Logs** to **System › Activity Log › Emails Grid** (in
  the Activity Log's own menu: **Emails grid**, group **Pages**), behind the permissions above. A role that is not
  at **Resource Access** **All** gets them added by hand.
- Retention runs with the Activity Log's nightly retention job; the 1.x cron job `hryvinskyi_email_logger_clear_logs`
  is gone.
- Every `Api/` type of 1.1.0 but `ConfigInterface` is gone, `LogHandlerInterface` included, which has no
  replacement. See the [changelog](CHANGELOG.md). `ConfigInterface` keeps its name and takes `?int $storeId`; its
  methods are renamed: `isEmailLoggingEnabled()` is `isEnabled()`, `isLoggingErrorsEnabled()` is `logsFailures()`,
  `isSaveEmailContentEnabled()` is `savesContent()`, `getEmailLogSentTtl()` is `getSentRetentionDays()` and
  `getEmailLogFailedTtl()` is `getFailedRetentionDays()`. `savesAttachments()` and `getAttachmentMaxBytes()` are
  added.
- The settings are copied to the **Email Log** section (`email_logger/*`). The old rows
  (`system/hryvinskyi_email_log/*`) stay in `core_config_data`: 2.0 never reads them, and 1.1.0 reads only them, so
  code taken back to 1.1.0 keeps logging as it was set. Once the upgrade is final, remove them:
  `DELETE FROM core_config_data WHERE path LIKE 'system/hryvinskyi_email_log/%';`
- `setup:upgrade` journals every email 1.x logged: each gets an activity of the Email channel, attributed to
  "unknown (logged before 2.0)" at the time it was sent, its addresses are stored one by one, and its content is
  decoded. While the Activity Log journal is switched off, those emails get their addresses and content but no
  activity: the Emails grid lists them without a View link. The cron job
  `hryvinskyi_email_logger_journal_unlinked_entries` (group `default`, every 15 minutes) journals them, at most 5,000
  per run, once the journal is on; while it is off, the job does nothing. No email is journaled twice, even when
  the job and `setup:upgrade` run at the same time: the upgrade journals each email in a transaction of its own, and
  an email the job journaled first is left with the job's activity while the upgrade goes on with the next one.
- 1.x stored the content of an email with attachments, or with both an HTML and a plain-text version, as its whole
  MIME body. The upgrade keeps only the email's text: its first HTML part, or its first plain-text part when it has
  no HTML one, decoded. The attached files are not carried over, since 1.x kept no record of them; an email whose
  body holds no text part keeps no content, and cannot be resent. 1.x stored content in a 64 KB column and cut longer
  content without a word, typically the body of an email with a PDF. Such a body is still read as MIME, and only
  its whole parts count: the first whole HTML part is kept, else the first whole plain-text part, and when no text
  part is whole the email keeps no content. The
  raw MIME body is never kept as an email's content. The body is read from its first delimiter line, so the note
  some mail libraries write before it is skipped. A body counts as MIME only when the part after that line opens
  with a header block that names a Content-Type, so a plain-text email with a line of dashes in it stays plain text.
- Magento 2.4.6 or later and the Activity Log are required.

## License
MIT.
