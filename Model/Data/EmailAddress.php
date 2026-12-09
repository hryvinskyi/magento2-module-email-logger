<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Data;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\Data\EmailAddressInterface;
use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;

/**
 * An address of a logged mail with the header it was named in; created through its generated factory
 */
class EmailAddress implements EmailAddressInterface
{
    /**
     * @param AddressRole $role
     * @param MailAddressInterface $address
     */
    public function __construct(
        private readonly AddressRole $role,
        private readonly MailAddressInterface $address
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getRole(): AddressRole
    {
        return $this->role;
    }

    /**
     * @inheritDoc
     */
    public function getEmail(): string
    {
        return $this->address->getEmail();
    }

    /**
     * @inheritDoc
     */
    public function getName(): ?string
    {
        return $this->address->getName();
    }
}
