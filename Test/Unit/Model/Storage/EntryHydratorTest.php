<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Storage;

use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterfaceFactory;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterfaceFactory;
use Hryvinskyi\EmailLogger\Model\Data\EmailAddress;
use Hryvinskyi\EmailLogger\Model\Data\EmailAttachment;
use Hryvinskyi\EmailLogger\Model\Data\EmailLogEntry;
use Hryvinskyi\EmailLogger\Model\Storage\EntryHydrator;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterfaceFactory;
use Hryvinskyi\EmailTransport\Model\Data\MailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A stored row becomes an entry: rows written before addresses and content types existed still read, and a stored
 * value outside its closed set is refused rather than guessed
 */
class EntryHydratorTest extends TestCase
{
    public function testARowWithoutCopyAddressesOrContentReadsAsEmptyCopyListsAndNoContent(): void
    {
        $entry = $this->hydrator()->entry($this->row(['email_cc' => null, 'email_bcc' => null]), [], []);

        self::assertSame('', $entry->getCc());
        self::assertSame('', $entry->getBcc());
        self::assertFalse($entry->hasContent());
        self::assertNull($entry->getContentType());
    }

    public function testARowWithContentReadsItsContentType(): void
    {
        $entry = $this->hydrator()->entry($this->row(['has_content' => '1', 'content_type' => 'plain']), [], []);

        self::assertTrue($entry->hasContent());
        self::assertSame('plain', $entry->getContentType()?->value);
    }

    /**
     * @return array<string, array{\Closure(self): mixed, string}>
     */
    public static function valuesOutsideTheirSet(): array
    {
        return [
            'a status' => [
                static fn (self $test): mixed => $test->hydrator()->entry(
                    $test->row(['sending_status' => 'queued']),
                    [],
                    []
                ),
                'queued',
            ],
            'a content type' => [
                static fn (self $test): mixed => $test->hydrator()->entry(
                    $test->row(['has_content' => '1', 'content_type' => null]),
                    [],
                    []
                ),
                'content type',
            ],
            'an address role' => [
                static fn (self $test): mixed => $test->hydrator()->address(
                    ['role' => 'sender', 'email' => 'jane@example.com', 'name' => null]
                ),
                'sender',
            ],
            'a file disposition' => [
                static fn (self $test): mixed => $test->hydrator()->attachment([
                    'attachment_id' => '3',
                    'log_entry_id' => '7',
                    'file_name' => 'invoice.pdf',
                    'content_type' => 'application/pdf',
                    'disposition' => 'detached',
                    'content_id' => null,
                    'size' => '84',
                    'is_saved' => '1',
                ]),
                'detached',
            ],
        ];
    }

    /**
     * @dataProvider valuesOutsideTheirSet
     * @param \Closure(self): mixed $read
     * @param string $named
     */
    #[DataProvider('valuesOutsideTheirSet')]
    public function testAStoredValueOutsideItsSetIsRefusedByName(\Closure $read, string $named): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($named);

        $read($this);
    }

    /**
     * @return EntryHydrator
     */
    public function hydrator(): EntryHydrator
    {
        $entries = $this->createMock(EmailLogEntryInterfaceFactory::class);
        $entries->method('create')->willReturnCallback(
            static fn (array $data): EmailLogEntryInterface => (new \ReflectionClass(EmailLogEntry::class))
                ->newInstanceArgs($data)
        );
        $addresses = $this->createMock(EmailAddressInterfaceFactory::class);
        $addresses->method('create')->willReturnCallback(
            static fn (array $data): EmailAddressInterface => (new \ReflectionClass(EmailAddress::class))
                ->newInstanceArgs($data)
        );

        $mailAddresses = $this->createMock(MailAddressInterfaceFactory::class);
        $mailAddresses->method('create')->willReturnCallback(
            static fn (array $data): MailAddressInterface => (new \ReflectionClass(MailAddress::class))
                ->newInstanceArgs($data)
        );

        $attachments = $this->createMock(EmailAttachmentInterfaceFactory::class);
        $attachments->method('create')->willReturnCallback(
            static fn (array $data): EmailAttachmentInterface => (new \ReflectionClass(EmailAttachment::class))
                ->newInstanceArgs($data)
        );

        return new EntryHydrator($entries, $addresses, $mailAddresses, $attachments);
    }

    /**
     * A stored row as the reader selects it, with the given columns changed
     *
     * @param array<string, string|null> $changes
     * @return array<string, string|null>
     */
    public function row(array $changes): array
    {
        return array_merge([
            'log_entry_id' => '7',
            'activity_id' => null,
            'correlation_id' => null,
            'email_sender' => 'Store <store@example.com>',
            'email_recipient' => 'Jane <jane@example.com>',
            'email_cc' => '',
            'email_bcc' => '',
            'email_subject' => 'Hello',
            'has_content' => '0',
            'content_type' => null,
            'store_id' => '1',
            'sending_status' => 'sent',
            'sending_message' => null,
            'time_of_sending_mail' => '2026-01-01 10:00:00',
        ], $changes);
    }
}
