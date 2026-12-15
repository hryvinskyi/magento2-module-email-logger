<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Model\Resend;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\EmailResenderInterface;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\RecordingTransportFactory;
use Hryvinskyi\EmailTransport\Api\Data\BodyType;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\MailException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * The resender sends a logged mail in the store view it was first sent from, or in the default store view when that
 * one is gone, and gives the process back its own store view whatever the transport does
 *
 * Each test begins in the admin store, where a resend from the admin begins.
 */
#[DbIsolation(true)]
class EmailResenderTest extends TestCase
{
    private const DELETED_STORE_ID = 9999;

    /**
     * Each property of this test accepts null and is read through its accessor: the integration framework of
     * some Magento versions sets every property of a test class to null once the class has run.
     *
     * @var RecordingTransportFactory|null
     */
    private ?RecordingTransportFactory $transports = null;

    /**
     * @var int|null
     */
    private ?int $storeBefore = null;

    protected function setUp(): void
    {
        $this->transports = RecordingTransportFactory::replaceIn(self::objects());
        $stores = self::service(StoreManagerInterface::class);
        $this->storeBefore = (int) $stores->getStore()->getId();
        $stores->setCurrentStore(Store::DEFAULT_STORE_ID);
    }

    protected function tearDown(): void
    {
        self::service(StoreManagerInterface::class)->setCurrentStore($this->storeBefore());
        RecordingTransportFactory::restore(self::objects());
    }

    #[Config('hryvinskyi_activity_log/general/enabled', '1')]
    #[Config('email_logger/general/enabled', '1', ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testAMailOfAStoreViewThatNoLongerExistsIsResentFromTheDefaultStoreView(): void
    {
        $originalId = $this->seed(self::DELETED_STORE_ID);

        $activityId = self::service(EmailResenderInterface::class)->resend($originalId)->getActivityId();

        self::assertCount(1, $this->transports()->sent());
        self::assertNotNull($activityId, 'The resent mail is logged where the default store view logs mail.');
        $resent = self::service(EmailLogEntryRepositoryInterface::class)->getByActivityId($activityId);
        self::assertNotNull($resent);
        self::assertSame(
            (int) self::service(StoreManagerInterface::class)->getDefaultStoreView()?->getId(),
            $resent->getStoreId()
        );
    }

    #[Config('system/smtp/disable', '0', ScopeInterface::SCOPE_STORE, 'default')]
    public function testATransportFailureReachesTheCallerWithTheCallersStoreGivenBack(): void
    {
        $originalId = $this->seed((int) self::service(StoreManagerInterface::class)->getStore('default')->getId());
        $failure = new MailException(__('Transport error: Unable to send mail at this time.'));
        $this->transports()->failWith($failure);

        try {
            self::service(EmailResenderInterface::class)->resend($originalId);
            self::fail('The caller was not told the mail failed.');
        } catch (MailException $thrown) {
            self::assertSame($failure, $thrown);
        }

        self::assertSame(
            Store::DEFAULT_STORE_ID,
            (int) self::service(StoreManagerInterface::class)->getStore()->getId()
        );
    }

    public function testAMailThatIsNotLoggedIsRefusedWithASentence(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The email log entry with ID "987654" does not exist.');

        self::service(EmailResenderInterface::class)->resend(987654);
    }

    /**
     * Store a logged HTML mail to Jane under the given store view
     *
     * @param int $storeId
     * @return int The entry id
     */
    private function seed(int $storeId): int
    {
        $entries = self::objects()->create(EmailEntries::class);
        self::assertInstanceOf(EmailEntries::class, $entries);

        [$entryId] = $entries->journaled($entries->mail(
            addresses: [
                $entries->address(AddressRole::From, 'store@example.com', 'Store'),
                $entries->address(AddressRole::To, 'jane@example.com', 'Jane Doe'),
            ],
            storeId: $storeId,
            content: '<p>Hello</p>',
            contentType: BodyType::Html
        ));

        return $entryId;
    }

    /**
     * A shared service from the real container, typed
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::objects()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * @return ObjectManager
     */
    private static function objects(): ObjectManager
    {
        $objects = Bootstrap::getObjectManager();
        self::assertInstanceOf(ObjectManager::class, $objects);

        return $objects;
    }

    /**
     * @return RecordingTransportFactory
     */
    private function transports(): RecordingTransportFactory
    {
        return $this->transports ?? self::fail('The transports are set before each test.');
    }

    /**
     * The store the test began in
     *
     * @return int
     */
    private function storeBefore(): int
    {
        return $this->storeBefore ?? self::fail('The store is read before each test.');
    }
}
