<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\ResourceModel\EmailLogEntry\Grid;

use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/**
 * The rows of the Emails grid, which never carry a message's content
 *
 * The grid's data reaches every admin who may view email logs, with or without the permission to read message
 * content, and a hidden column is one click from visible. So only the listed columns are selected: the content is
 * neither sent to the browser nor read from the database.
 */
class Collection extends SearchResult
{
    private const array COLUMNS = [
        EntryTable::ID,
        EntryTable::ACTIVITY_ID,
        EntryTable::SENDER,
        EntryTable::RECIPIENTS,
        EntryTable::CC,
        EntryTable::BCC,
        EntryTable::SUBJECT,
        EntryTable::STORE_ID,
        EntryTable::STATUS,
        EntryTable::STATUS_MESSAGE,
        EntryTable::SENT_AT,
    ];

    /**
     * Select the listed columns of the logged mails
     *
     * @return $this
     */
    protected function _initSelect()
    {
        $this->getSelect()->from(['main_table' => $this->getMainTable()], self::COLUMNS);

        return $this;
    }
}
