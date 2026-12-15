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
    public const TABLE = 'hryvinskyi_email_log';
    public const ID = 'log_entry_id';
    public const ACTIVITY_ID = 'activity_id';
    public const CORRELATION_ID = 'correlation_id';
    public const SENDER = 'email_sender';
    public const RECIPIENTS = 'email_recipient';
    public const CC = 'email_cc';
    public const BCC = 'email_bcc';
    public const SUBJECT = 'email_subject';
    public const CONTENT = 'email_content';
    public const CONTENT_TYPE = 'content_type';
    public const STORE_ID = 'store_id';
    public const STATUS = 'sending_status';
    public const STATUS_MESSAGE = 'sending_message';
    public const SENT_AT = 'time_of_sending_mail';
    public const RESENT_FROM_ID = 'resent_from_entry_id';

    /**
     * The most bytes the saved content of a mail can hold: the largest MEDIUMTEXT
     */
    public const CONTENT_MAX_LENGTH = 16777215;

    public const ADDRESS_TABLE = 'hryvinskyi_email_log_address';
    public const ADDRESS_ID = 'address_id';
    public const ADDRESS_ENTRY_ID = 'log_entry_id';
    public const ADDRESS_ROLE = 'role';
    public const ADDRESS_EMAIL = 'email';
    public const ADDRESS_NAME = 'name';

    /**
     * Longest display name the address table stores
     */
    public const ADDRESS_NAME_MAX_LENGTH = 255;

    public const ATTACHMENT_TABLE = 'hryvinskyi_email_log_attachment';
    public const ATTACHMENT_ID = 'attachment_id';
    public const ATTACHMENT_ENTRY_ID = 'log_entry_id';
    public const ATTACHMENT_FILE_NAME = 'file_name';
    public const ATTACHMENT_CONTENT_TYPE = 'content_type';
    public const ATTACHMENT_DISPOSITION = 'disposition';
    public const ATTACHMENT_CONTENT_ID = 'content_id';
    public const ATTACHMENT_SIZE = 'size';
    public const ATTACHMENT_CONTENT = 'content';

    /**
     * Longest file name the attachment table stores
     */
    public const ATTACHMENT_FILE_NAME_MAX_LENGTH = 255;

    /**
     * Longest media type the attachment table stores
     */
    public const ATTACHMENT_CONTENT_TYPE_MAX_LENGTH = 128;

    /**
     * Longest Content-ID the attachment table stores
     */
    public const ATTACHMENT_CONTENT_ID_MAX_LENGTH = 255;
}
