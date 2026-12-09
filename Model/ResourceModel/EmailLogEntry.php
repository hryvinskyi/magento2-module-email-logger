<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\ResourceModel;

use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The table of logged mails and its id, for the admin grid and its mass actions, which select rows by that id
 */
class EmailLogEntry extends AbstractDb
{
    /**
     * Bind the resource to its table
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(EntryTable::TABLE, EntryTable::ID);
    }
}
