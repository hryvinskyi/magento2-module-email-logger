<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Resend;

use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterface;
use Hryvinskyi\EmailTransport\Api\Data\RecipientHeader;
use Hryvinskyi\EmailTransport\Api\MessageRewriterInterface;
use Hryvinskyi\EmailTransport\Exception\UnsupportedMessageException;
use Magento\Framework\Mail\EmailMessageInterface;

/**
 * A rewriter that keeps every write it is asked for, in order, and changes no mail
 *
 * Given a refusal for the body or for the recipients, it throws that refusal when asked for that write, as the port
 * does for a mail no adapter can rewrite or for an address the mail library refuses.
 */
class RecordingMessageRewriter implements MessageRewriterInterface
{
    /**
     * The writes asked for, in order: "body", or the name of the header written
     *
     * @var list<string>
     */
    public array $writes = [];

    /**
     * @var EmailMessageInterface|null
     */
    public ?EmailMessageInterface $bodyWrittenTo = null;

    /**
     * @var MailBodyInterface|null
     */
    public ?MailBodyInterface $body = null;

    /**
     * @var list<MailAttachmentInterface>
     */
    public array $files = [];

    /**
     * The recipients written, by the name of their header
     *
     * @var array<string, list<MailAddressInterface>>
     */
    public array $recipients = [];

    /**
     * @param UnsupportedMessageException|null $bodyRefusal Thrown when the body is written
     * @param UnsupportedMessageException|null $recipientRefusal Thrown when recipients are written
     */
    public function __construct(
        private readonly ?UnsupportedMessageException $bodyRefusal = null,
        private readonly ?UnsupportedMessageException $recipientRefusal = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function canRewrite(EmailMessageInterface $message): bool
    {
        return $this->bodyRefusal === null && $this->recipientRefusal === null;
    }

    /**
     * @inheritDoc
     */
    public function replaceRecipients(EmailMessageInterface $message, RecipientHeader $header, array $addresses): void
    {
        $this->writes[] = $header->value;
        if ($this->recipientRefusal !== null) {
            throw $this->recipientRefusal;
        }

        $this->recipients[$header->value] = $addresses;
    }

    /**
     * @inheritDoc
     */
    public function replaceTextHeader(EmailMessageInterface $message, string $name, ?string $value): void
    {
        $this->writes[] = $name;
    }

    /**
     * @inheritDoc
     */
    public function replaceSubject(EmailMessageInterface $message, string $subject): void
    {
        $this->writes[] = 'Subject';
    }

    /**
     * @inheritDoc
     */
    public function replaceBody(EmailMessageInterface $message, MailBodyInterface $body, array $files): void
    {
        $this->writes[] = 'body';
        if ($this->bodyRefusal !== null) {
            throw $this->bodyRefusal;
        }

        $this->bodyWrittenTo = $message;
        $this->body = $body;
        $this->files = $files;
    }
}
