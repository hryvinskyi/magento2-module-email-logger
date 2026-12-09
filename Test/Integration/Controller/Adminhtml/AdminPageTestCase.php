<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Integration\Controller\Adminhtml;

use Hryvinskyi\ActivityLog\Api\ActivityRepositoryInterface;
use Hryvinskyi\EmailLogger\Api\Data\EmailAttachmentInterface;
use Hryvinskyi\EmailLogger\Api\EmailLogEntryRepositoryInterface;
use Hryvinskyi\EmailLogger\Model\Storage\NewAttachment;
use Hryvinskyi\EmailLogger\Test\Integration\Fixture\EmailEntries;
use Hryvinskyi\EmailTransport\Api\Data\AttachmentDisposition;
use Laminas\Http\Header\HeaderInterface;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Backend\Model\Authorization\RoleLocator;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Request;
use Magento\TestFramework\Response;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Admin pages of the email log, dispatched through the real admin stack as a logged-in admin
 *
 * The admin's role is denied a resource in the access list built for this process; the list is rebuilt from the
 * stored roles when each test ends, so a denial never outlives its test.
 */
abstract class AdminPageTestCase extends AbstractBackendController
{
    protected function tearDown(): void
    {
        self::service(AclBuilder::class)->resetRuntimeAcl();
        parent::tearDown();
    }

    /**
     * The fixture that stores logged mails
     *
     * @return EmailEntries
     */
    protected static function entries(): EmailEntries
    {
        $entries = Bootstrap::getObjectManager()->create(EmailEntries::class);
        self::assertInstanceOf(EmailEntries::class, $entries);

        return $entries;
    }

    /**
     * A file of a mail to be stored, with its bytes or, given null, listed without them
     *
     * @param string $fileName
     * @param string|null $content
     * @param int $size
     * @param string $contentType
     * @param AttachmentDisposition $disposition
     * @param string|null $contentId
     * @return NewAttachment
     */
    protected static function attachment(
        string $fileName,
        ?string $content,
        int $size,
        string $contentType = 'application/pdf',
        AttachmentDisposition $disposition = AttachmentDisposition::Attachment,
        ?string $contentId = null
    ): NewAttachment {
        $attachment = Bootstrap::getObjectManager()->create(NewAttachment::class, [
            'fileName' => $fileName,
            'contentType' => $contentType,
            'disposition' => $disposition,
            'size' => $size,
            'content' => $content,
            'contentId' => $contentId,
        ]);
        self::assertInstanceOf(NewAttachment::class, $attachment);

        return $attachment;
    }

    /**
     * The stored files of a logged mail, in the order the mail held them
     *
     * @param int $entryId
     * @return list<EmailAttachmentInterface>
     */
    protected static function attachmentsOf(int $entryId): array
    {
        return self::service(EmailLogEntryRepositoryInterface::class)->get($entryId)->getAttachments();
    }

    /**
     * Whether the log still holds the entry
     *
     * @param int $entryId
     * @return bool
     */
    protected static function entryExists(int $entryId): bool
    {
        try {
            self::service(EmailLogEntryRepositoryInterface::class)->get($entryId);
        } catch (NoSuchEntityException) {
            return false;
        }

        return true;
    }

    /**
     * Whether the journal still holds the activity
     *
     * @param int $activityId
     * @return bool
     */
    protected static function activityExists(int $activityId): bool
    {
        try {
            self::service(ActivityRepositoryInterface::class)->get($activityId);
        } catch (NoSuchEntityException) {
            return false;
        }

        return true;
    }

    /**
     * Take one resource away from the logged-in admin's role, keeping every other one
     *
     * @param string $resource
     * @return void
     */
    protected function deny(string $resource): void
    {
        $roleId = self::service(RoleLocator::class)->getAclRoleId();
        self::assertIsScalar($roleId, 'No admin is logged in.');
        $role = (string) $roleId;
        self::assertNotSame('', $role, 'No admin is logged in.');
        $acl = self::service(AclBuilder::class)->getAcl();
        $acl->deny($role, $resource);

        self::assertFalse($acl->isAllowed($role, $resource));
    }

    /**
     * Dispatch a POST to an admin URL
     *
     * @param string $uri
     * @param array<string, mixed> $post
     * @return void
     */
    protected function post(string $uri, array $post = []): void
    {
        $this->httpRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->httpRequest()->setPostValue($post);
        $this->dispatch($uri);
    }

    /**
     * Dispatch an action that answers with a file, and return what it sends
     *
     * The admin logged in by the test has not seen a page yet, and a file asked for as the first page after login is
     * answered with a redirect to the start page instead, so the session is told that page was seen.
     *
     * @param string $uri
     * @return string
     */
    protected function download(string $uri): string
    {
        $session = $this->_auth->getAuthStorage();
        self::assertInstanceOf(AdminSession::class, $session);
        $session->setIsFirstPageAfterLogin(false);
        $this->dispatch($uri);

        return $this->body();
    }

    /**
     * A shared service from the real container
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected static function service(string $class): object
    {
        $service = Bootstrap::getObjectManager()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * @return Request
     */
    protected function httpRequest(): Request
    {
        $request = $this->getRequest();
        self::assertInstanceOf(Request::class, $request);

        return $request;
    }

    /**
     * @return Response
     */
    protected function httpResponse(): Response
    {
        $response = $this->getResponse();
        self::assertInstanceOf(Response::class, $response);

        return $response;
    }

    /**
     * @return string
     */
    protected function body(): string
    {
        return (string) $this->httpResponse()->getBody();
    }

    /**
     * The value of a response header, or null when it was not sent
     *
     * @param string $name
     * @return string|null
     */
    protected function header(string $name): ?string
    {
        $header = $this->httpResponse()->getHeader($name);
        if ($header === false) {
            return null;
        }

        self::assertInstanceOf(HeaderInterface::class, $header);

        return $header->getFieldValue();
    }

    /**
     * The elements of the answered page an XPath expression selects, read the way a browser reads the page
     *
     * @param string $expression
     * @return list<\DOMElement>
     */
    protected function elements(string $expression): array
    {
        $html = $this->body();
        self::assertNotSame('', $html, 'The page is empty.');

        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $nodes = (new \DOMXPath($document))->query($expression);
        self::assertNotFalse($nodes, $expression . ' is a valid expression');

        $elements = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    /**
     * An element's text as a reader sees it, with runs of white space as one space
     *
     * @param \DOMElement $element
     * @return string
     */
    protected static function text(\DOMElement $element): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $element->textContent));
    }
}
