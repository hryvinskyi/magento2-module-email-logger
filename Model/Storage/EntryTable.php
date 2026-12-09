<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Storage;

/**
 * Where logged mails are stored: one row per mail, one row per address it named, and one row per file it carried
 */
class EntryTable
{
    public const string TABLE = 'hryvinskyi_email_log';
    public const string ID = 'log_entry_id';
    public const string ACTIVITY_ID = 'activity_id';
    public const string CORRELATION_ID = 'correlation_id';
    public const string SENDER = 'email_sender';
    public const string RECIPIENTS = 'email_recipient';
    public const string CC = 'email_cc';
    public const string BCC = 'email_bcc';
    public const string SUBJECT = 'email_subject';
    public const string CONTENT = 'email_content';
    public const string CONTENT_TYPE = 'content_type';
    public const string STORE_ID = 'store_id';
    public const string STATUS = 'sending_status';
    public const string STATUS_MESSAGE = 'sending_message';
    public const string SENT_AT = 'time_of_sending_mail';
    public const string RESENT_FROM_ID = 'resent_from_entry_id';

    /**
     * The most bytes the saved content of a mail can hold: the largest MEDIUMTEXT
     */
    public const int CONTENT_MAX_LENGTH = 16777215;

    public const string ADDRESS_TABLE = 'hryvinskyi_email_log_address';
    public const string ADDRESS_ID = 'address_id';
    public const string ADDRESS_ENTRY_ID = 'log_entry_id';
    public const string ADDRESS_ROLE = 'role';
    public const string ADDRESS_EMAIL = 'email';
    public const string ADDRESS_NAME = 'name';

    /**
     * Longest display name the address table stores
     */
    public const int ADDRESS_NAME_MAX_LENGTH = 255;

    public const string ATTACHMENT_TABLE = 'hryvinskyi_email_log_attachment';
    public const string ATTACHMENT_ID = 'attachment_id';
    public const string ATTACHMENT_ENTRY_ID = 'log_entry_id';
    public const string ATTACHMENT_FILE_NAME = 'file_name';
    public const string ATTACHMENT_CONTENT_TYPE = 'content_type';
    public const string ATTACHMENT_DISPOSITION = 'disposition';
    public const string ATTACHMENT_CONTENT_ID = 'content_id';
    public const string ATTACHMENT_SIZE = 'size';
    public const string ATTACHMENT_CONTENT = 'content';

    /**
     * Longest file name the attachment table stores
     */
    public const int ATTACHMENT_FILE_NAME_MAX_LENGTH = 255;

    /**
     * Longest media type the attachment table stores
     */
    public const int ATTACHMENT_CONTENT_TYPE_MAX_LENGTH = 128;

    /**
     * Longest Content-ID the attachment table stores
     */
    public const int ATTACHMENT_CONTENT_ID_MAX_LENGTH = 255;
}
