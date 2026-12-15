<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Plugin;

use Hryvinskyi\ActivityLog\Api\ActivityRepositoryInterface;
use Hryvinskyi\ActivityLog\Api\Data\ActivityInterface;
use Hryvinskyi\ActivityLog\Model\ResourceModel\Activity as ActivityResource;
use Hryvinskyi\EmailLogger\Api\Data\EmailLogEntryInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Journal\EmailChannel;
use Hryvinskyi\EmailLogger\Model\Recording\MailRecorder;
use Hryvinskyi\EmailLogger\Model\Recording\RecordedSending;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Hryvinskyi\EmailLogger\Plugin\Mail\RecordSentMail;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAttachmentInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\Data\MailBodyInterfaceFactory;
use Hryvinskyi\EmailTransport\Api\MessageRewriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Interception\PluginList\PluginList;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\Mail\Address;
use Magento\Framework\Mail\AddressFactory;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePartInterface;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use Magento\Framework\Mail\TransportInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Mail\TransportInterfaceMock;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Sends mail through the store's mail transport and reads what was logged of it
 *
 * The transport is the integration framework's own, which hands each mail to a callback instead of a mail server; the
 * store's plugins on the transport run around it as they run around the real one. Each test sees only the activities
 * and entries recorded since it began.
 */
abstract class MailSendingTestCase extends TestCase
{
    protected const SUBJECT = 'Your order #100000001';
    protected const HTML = '<p style="color:#333">Grüße — your order of 100% wool socks has been shipped and is on its'
        . ' way to you now; thank you for shopping with us.</p>';
    protected const LOGGED_ERROR = 'The email could not be logged.';

    /**
     * The classes that hold the recording's collaborators once built
     */
    private const RECORDING_CHAIN = [RecordSentMail::class, RecordedSending::class, MailRecorder::class];

    /**
     * Each property is set before every test and read through its accessor: the integration framework of some
     * Magento versions sets every property of a test class to null once the class has run.
     *
     * @var ObjectManager|null
     */
    private ?ObjectManager $objects = null;

    /**
     * @var AdapterInterface|null
     */
    private ?AdapterInterface $connection = null;

    /**
     * @var int|null
     */
    private ?int $lastActivityId = null;

    /**
     * @var int|null
     */
    private ?int $lastEntryId = null;

    /**
     * The mails the transport was handed, in order
     *
     * @var list<EmailMessageInterface>|null
     */
    private ?array $delivered = null;

    protected function setUp(): void
    {
        $objects = Bootstrap::getObjectManager();
        self::assertInstanceOf(ObjectManager::class, $objects);
        $this->objects = $objects;
        $this->connection = $this->service(ResourceConnection::class)->getConnection();
        $this->forgetRecordingChain();
        $this->lastActivityId = $this->lastId(ActivityResource::TABLE, ActivityResource::ID_FIELD);
        $this->lastEntryId = $this->lastId(EntryTable::TABLE, EntryTable::ID);
        $this->delivered = [];
    }

    protected function tearDown(): void
    {
        $this->forgetRecordingChain();
        $this->delivered = [];
    }

    /**
     * The mails the transport was handed in this test, in order
     *
     * @return list<EmailMessageInterface>
     */
    protected function delivered(): array
    {
        return $this->delivered ?? self::fail('The delivered mails are reset before each test.');
    }

    /**
     * @return ObjectManager
     */
    private function objects(): ObjectManager
    {
        return $this->objects ?? self::fail('The object manager is set before each test.');
    }

    /**
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->connection ?? self::fail('The connection is set before each test.');
    }

    /**
     * The last activity id before the test began
     *
     * @return int
     */
    private function lastActivityId(): int
    {
        return $this->lastActivityId ?? self::fail('The last activity id is read before each test.');
    }

    /**
     * The last entry id before the test began
     *
     * @return int
     */
    private function lastEntryId(): int
    {
        return $this->lastEntryId ?? self::fail('The last entry id is read before each test.');
    }

    /**
     * An HTML mail with every kind of address, its body quoted-printable as Magento builds it by default
     *
     * @return EmailMessageInterface
     */
    protected function mail(): EmailMessageInterface
    {
        return $this->mailOfParts([
            $this->service(MimePartInterfaceFactory::class)->create(['content' => self::HTML]),
        ]);
    }

    /**
     * The mail of mail(), its body made of the given parts of Magento's own
     *
     * @param list<MimePartInterface> $parts
     * @return EmailMessageInterface
     */
    protected function mailOfParts(array $parts): EmailMessageInterface
    {
        return $this->service(EmailMessageInterfaceFactory::class)->create([
            'body' => $this->service(MimeMessageInterfaceFactory::class)->create(['parts' => $parts]),
            'to' => [$this->address('jane@example.com', 'Jane Doe'), $this->address('second@example.com')],
            'from' => [$this->address('store@example.com', 'Store')],
            'cc' => [$this->address('copy@example.com')],
            'bcc' => [$this->address('hidden@example.com', 'Hidden')],
            'replyTo' => [$this->address('support@example.com', 'Support')],
            'subject' => self::SUBJECT,
        ]);
    }

    /**
     * The HTML mail of mail(), carrying the given files
     *
     * Magento's own message factories cannot build a mail with files that every mail model keeps, so the HTML and
     * the files are written as the body through the store's rewrite port, which builds it in the model the mail holds:
     * the content alone without a file, the files shown inside it beside it in a related part, the attached ones
     * after it in a mixed part.
     *
     * @param list<MailAttachmentInterface> $files
     * @return EmailMessageInterface
     */
    protected function mailCarrying(array $files): EmailMessageInterface
    {
        $mail = $this->mail();
        $this->service(MessageRewriterInterface::class)->replaceBody(
            $mail,
            $this->service(MailBodyInterfaceFactory::class)->create([
                'content' => self::HTML,
                'type' => BodyType::Html,
            ]),
            $files
        );

        return $mail;
    }

    /**
     * A file to carry, with its bytes
     *
     * @param string $fileName
     * @param string $contentType
     * @param string $bytes
     * @param AttachmentDisposition $disposition
     * @param string|null $contentId
     * @return MailAttachmentInterface
     */
    protected function file(
        string $fileName,
        string $contentType,
        string $bytes,
        AttachmentDisposition $disposition = AttachmentDisposition::Attachment,
        ?string $contentId = null
    ): MailAttachmentInterface {
        return $this->service(MailAttachmentInterfaceFactory::class)->create([
            'fileName' => $fileName,
            'contentType' => $contentType,
            'disposition' => $disposition,
            'content' => $bytes,
            'contentId' => $contentId,
        ]);
    }

    /**
     * @param string $email
     * @param string|null $name
     * @return Address
     */
    protected function address(string $email, ?string $name = null): Address
    {
        return $this->service(AddressFactory::class)->create(['email' => $email, 'name' => $name]);
    }

    /**
     * What Magento's mail transport throws when the server refuses a mail: its own text, the server's answer inside
     *
     * @return MailException
     */
    protected function refusal(): MailException
    {
        return new MailException(
            __('Transport error: Unable to send mail at this time.'),
            new \RuntimeException('550 mailbox unavailable')
        );
    }

    /**
     * A mail transport with every plugin the store declares on the transport; it hands the mail to a callback instead
     * of a mail server, and fails with the given exception when one is given
     *
     * The framework's test transport is asked for by name: the container's choice for the transport interface is the
     * store's real one. The callback runs where the innermost plugin of the transport runs, so a given action on the
     * sent mail stands in for what such a plugin does to it.
     *
     * @param EmailMessageInterface $mail
     * @param \Throwable|null $failure
     * @param (\Closure(EmailMessageInterface): void)|null $onSend Done to the mail as it reaches the transport
     * @return TransportInterface
     */
    protected function transport(
        EmailMessageInterface $mail,
        ?\Throwable $failure = null,
        ?\Closure $onSend = null
    ): TransportInterface {
        $transport = $this->objects()->create(TransportInterfaceMock::class, [
            'message' => $mail,
            'onMessageSentCallback' => function (EmailMessageInterface $sent) use ($failure, $onSend): void {
                $this->delivered = [...$this->delivered(), $sent];
                if ($onSend !== null) {
                    $onSend($sent);
                }
                if ($failure !== null) {
                    throw $failure;
                }
            },
        ]);
        self::assertInstanceOf(TransportInterface::class, $transport);

        return $transport;
    }

    /**
     * Send the mail; what the sender caught
     *
     * @param TransportInterface $transport
     * @return \Throwable
     */
    protected function sendCatching(TransportInterface $transport): \Throwable
    {
        try {
            $transport->sendMessage();
        } catch (\Throwable $thrown) {
            return $thrown;
        }

        self::fail('The sender was not told the mail failed.');
    }

    /**
     * The one activity of the "email" channel recorded since the test began
     *
     * @return ActivityInterface
     */
    protected function onlyNewEmailActivity(): ActivityInterface
    {
        $ids = $this->newEmailActivityIds();
        self::assertCount(1, $ids, 'One email activity is recorded.');

        return $this->service(ActivityRepositoryInterface::class)->get($ids[0]);
    }

    /**
     * The entry linked to the activity, the only entry stored since the test began
     *
     * @param ActivityInterface $activity
     * @return EmailLogEntryInterface
     */
    protected function entryOf(ActivityInterface $activity): EmailLogEntryInterface
    {
        self::assertCount(1, $this->newEntryIds(), 'One entry is stored.');
        $activityId = $activity->getId();
        self::assertNotNull($activityId);
        $entry = $this->service(EmailLogEntryRepositoryInterface::class)->getByActivityId($activityId);
        self::assertNotNull($entry, 'The entry is linked to the activity.');

        return $entry;
    }

    /**
     * @return void
     */
    protected function assertNothingLogged(): void
    {
        self::assertSame([], $this->newEmailActivityIds(), 'No email activity is recorded.');
        self::assertSame([], $this->newEntryIds(), 'No entry is stored.');
    }

    /**
     * @return list<int>
     */
    private function newEmailActivityIds(): array
    {
        $select = $this->connection()->select()
            ->from($this->table(ActivityResource::TABLE), [ActivityResource::ID_FIELD])
            ->where(ActivityResource::ID_FIELD . ' > ?', $this->lastActivityId())
            ->where('channel = ?', EmailChannel::CODE)
            ->order(ActivityResource::ID_FIELD);

        return $this->ids($select);
    }

    /**
     * @return list<int>
     */
    private function newEntryIds(): array
    {
        $select = $this->connection()->select()
            ->from($this->table(EntryTable::TABLE), [EntryTable::ID])
            ->where(EntryTable::ID . ' > ?', $this->lastEntryId());

        return $this->ids($select);
    }

    /**
     * @param \Magento\Framework\DB\Select $select
     * @return list<int>
     */
    private function ids(\Magento\Framework\DB\Select $select): array
    {
        return array_values(array_map(
            static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
            $this->connection()->fetchCol($select)
        ));
    }

    /**
     * @param string $table
     * @param string $idField
     * @return int
     */
    private function lastId(string $table, string $idField): int
    {
        $id = $this->connection()->fetchOne(
            $this->connection()->select()->from($this->table($table), ['MAX(' . $idField . ')'])
        );

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * @param string $table
     * @return string
     */
    private function table(string $table): string
    {
        return $this->service(ResourceConnection::class)->getTableName($table);
    }

    /**
     * @return int
     */
    protected function defaultStoreId(): int
    {
        return (int) $this->service(StoreManagerInterface::class)->getStore('default')->getId();
    }

    /**
     * Build the recording with the given collaborators in place of the container's
     *
     * @param array<string, object> $recorderArguments
     * @param array<string, object> $sendingArguments
     * @return void
     */
    protected function useRecordingChain(array $recorderArguments, array $sendingArguments): void
    {
        $recorder = $this->objects()->create(MailRecorder::class, $recorderArguments);
        $sending = $this->objects()->create(RecordedSending::class, ['recorder' => $recorder] + $sendingArguments);
        $plugin = $this->objects()->create(RecordSentMail::class, ['sending' => $sending]);
        $this->objects()->addSharedInstance($recorder, MailRecorder::class);
        $this->objects()->addSharedInstance($sending, RecordedSending::class);
        $this->objects()->addSharedInstance($plugin, RecordSentMail::class);
        $this->forgetPluginInstances();
    }

    /**
     * Drop the recording built so far, so the next mail builds it again from the container
     *
     * The interceptor takes its plugins from the plugin list, which keeps every plugin it built.
     *
     * @return void
     */
    private function forgetRecordingChain(): void
    {
        foreach (self::RECORDING_CHAIN as $class) {
            $this->objects()->removeSharedInstance($class);
        }
        $this->forgetPluginInstances();
    }

    /**
     * @return void
     */
    private function forgetPluginInstances(): void
    {
        $plugins = $this->objects()->get(PluginListInterface::class);
        if ($plugins instanceof PluginList) {
            (new \ReflectionProperty(PluginList::class, '_pluginInstances'))->setValue($plugins, []);
        }
    }

    /**
     * A logger that keeps what it was told: level, message and the exception given with it
     *
     * @return AbstractLogger&object{records: list<array{mixed, string, mixed}>}
     */
    protected function recordingLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /**
             * @var list<array{mixed, string, mixed}>
             */
            public array $records = [];

            /**
             * @param mixed $level
             * @param string|\Stringable $message
             * @param array<mixed> $context
             * @return void
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context['exception'] ?? null];
            }
        };
    }

    /**
     * A service from the container, typed
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function service(string $class): object
    {
        $service = $this->objects()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
