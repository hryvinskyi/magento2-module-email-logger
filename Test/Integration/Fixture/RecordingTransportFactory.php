<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Fixture;

use Hryvinskyi\EmailLogger\Model\Recording\MailRecorder;
use Hryvinskyi\EmailLogger\Model\Recording\RecordedSending;
use Hryvinskyi\EmailLogger\Model\Resend\EmailResender;
use Hryvinskyi\EmailLogger\Plugin\Mail\RecordSentMail;
use Magento\Framework\Interception\PluginList\PluginList;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\TransportInterface;
use Magento\Framework\Mail\TransportInterfaceFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\TestFramework\Mail\TransportInterfaceMock;
use Magento\TestFramework\ObjectManager;

/**
 * The mail transport factory for code that creates its own transport: it hands out the integration framework's test
 * transport, which gives each mail to a recording callback instead of a mail server
 *
 * The test transport is created through the object manager, so every plugin the store declares on the transport runs
 * around it as it runs around the real one. Put in place with replaceIn(), which also drops the shared services that
 * captured the container's factory or the recording built so far, and taken out again with restore().
 */
class RecordingTransportFactory extends TransportInterfaceFactory
{
    /**
     * The shared services that hold a transport factory or the recording's collaborators once built
     */
    private const CAPTURING = [
        EmailResender::class,
        RecordSentMail::class,
        RecordedSending::class,
        MailRecorder::class,
    ];

    /**
     * The mails the transport was handed, in order
     *
     * @var list<EmailMessageInterface>
     */
    private array $sent = [];

    /**
     * What the transport throws once it was handed a mail, or null when it takes every mail
     *
     * @var \Throwable|null
     */
    private ?\Throwable $failure = null;

    /**
     * Done to each mail as the transport is handed it, standing in for what a plugin closest to the transport does
     *
     * @var (\Closure(EmailMessageInterface): void)|null
     */
    private ?\Closure $onSend = null;

    /**
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(ObjectManagerInterface $objectManager)
    {
        parent::__construct($objectManager, TransportInterfaceMock::class);
    }

    /**
     * Put a recording factory in place of the container's
     *
     * @param ObjectManager $objects
     * @return self
     */
    public static function replaceIn(ObjectManager $objects): self
    {
        $factory = $objects->create(self::class);
        if (!$factory instanceof self) {
            throw new \LogicException('The recording transport factory could not be created.');
        }

        $objects->addSharedInstance($factory, TransportInterfaceFactory::class);
        self::forgetCapturing($objects);

        return $factory;
    }

    /**
     * Give the container its own factory back
     *
     * @param ObjectManager $objects
     * @return void
     */
    public static function restore(ObjectManager $objects): void
    {
        $objects->removeSharedInstance(TransportInterfaceFactory::class);
        self::forgetCapturing($objects);
    }

    /**
     * A transport for the mail that records it as it is sent
     *
     * @param array<string, mixed> $data
     * @return TransportInterface
     */
    public function create(array $data = []): TransportInterface
    {
        return parent::create($data + [
            'onMessageSentCallback' => function (mixed $message): void {
                if ($message instanceof EmailMessageInterface) {
                    $this->sent[] = $message;
                    if ($this->onSend !== null) {
                        ($this->onSend)($message);
                    }
                }
                if ($this->failure !== null) {
                    throw $this->failure;
                }
            },
        ]);
    }

    /**
     * Make the transport throw the given failure for every mail it is handed
     *
     * @param \Throwable $failure
     * @return void
     */
    public function failWith(\Throwable $failure): void
    {
        $this->failure = $failure;
    }

    /**
     * Do the given action to every mail the transport is handed, as a plugin closest to the transport would
     *
     * @param \Closure(EmailMessageInterface): void $onSend
     * @return void
     */
    public function onSend(\Closure $onSend): void
    {
        $this->onSend = $onSend;
    }

    /**
     * The mails the transport was handed, in order
     *
     * @return list<EmailMessageInterface>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * Drop the shared services built so far, so the next use builds them again from the container
     *
     * The interceptor takes its plugins from the plugin list, which keeps every plugin it built.
     *
     * @param ObjectManager $objects
     * @return void
     */
    private static function forgetCapturing(ObjectManager $objects): void
    {
        foreach (self::CAPTURING as $class) {
            $objects->removeSharedInstance($class);
        }

        $plugins = $objects->get(PluginListInterface::class);
        if ($plugins instanceof PluginList) {
            (new \ReflectionProperty(PluginList::class, '_pluginInstances'))->setValue($plugins, []);
        }
    }
}
