<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Api\Data;

use Hryvinskyi\EmailTransport\Api\Data\MailAddressInterface;

/**
 * One address a logged mail named, under the header it was named in
 *
 * The address and its name are the mail's own address, kept in the one spelling it is stored and looked up by.
 * Created through the generated EmailAddressInterfaceFactory with the arguments "role" and "address".
 *
 * @api
 */
interface EmailAddressInterface extends MailAddressInterface
{
    /**
     * The header the address was named in
     *
     * @return AddressRole
     */
    public function getRole(): AddressRole;
}
