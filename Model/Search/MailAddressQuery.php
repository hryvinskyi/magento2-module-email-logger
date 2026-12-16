<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Search;

use Hryvinskyi\EmailLogger\Api\Data\AddressRole;
use Hryvinskyi\EmailLogger\Api\MailAddressQueryInterface;
use Hryvinskyi\EmailLogger\Model\Storage\EntryTable;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper as DbHelper;
use Magento\Framework\DB\Select;

/**
 * The address queries of the journal search, run on the email log's tables
 *
 * The permission is asked of Magento's authorization, which answers for the role of whoever the area serves: the
 * signed-in admin, the admin user or integration behind an API token, or no role at all for cron and the console.
 * Once the search ties a query to the journal row it asks about, the query reads only that mail's addresses, through
 * their index.
 */
class MailAddressQuery implements MailAddressQueryInterface
{
    private const LOGS_RESOURCE = 'Hryvinskyi_EmailLogger::logs';
    private const MAIL = 'searched_mail';
    private const ADDRESS = 'searched_address';

    /**
     * @param ResourceConnection $resourceConnection
     * @param AuthorizationInterface $authorization
     * @param DbHelper $dbHelper
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly AuthorizationInterface $authorization,
        private readonly DbHelper $dbHelper
    ) {
    }

    /**
     * @inheritDoc
     */
    public function exactly(string $email, array $roles): ?Select
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || $roles === []) {
            return null;
        }

        return $this->mails()
            ?->where($this->addressColumn(EntryTable::ADDRESS_EMAIL) . ' = ?', $email)
            ->where(
                $this->addressColumn(EntryTable::ADDRESS_ROLE) . ' IN (?)',
                array_map(static fn (AddressRole $role): string => $role->value, $roles)
            );
    }

    /**
     * @inheritDoc
     */
    public function containing(string $word): ?Select
    {
        $word = mb_strtolower(trim($word));
        if ($word === '') {
            return null;
        }

        return $this->mails()?->where(
            $this->addressColumn(EntryTable::ADDRESS_EMAIL) . ' LIKE ?',
            $this->dbHelper->escapeLikeValue($word, ['position' => 'any'])
        );
    }

    /**
     * Journaled mails joined to their addresses, selecting only the log's activity id
     *
     * @return Select|null Null when the caller may not search addresses
     */
    private function mails(): ?Select
    {
        if (!$this->authorization->isAllowed(self::LOGS_RESOURCE)) {
            return null;
        }

        return $this->resourceConnection->getConnection()->select()
            ->from(
                [self::MAIL => $this->resourceConnection->getTableName(EntryTable::TABLE)],
                [EntryTable::ACTIVITY_ID]
            )
            ->join(
                [self::ADDRESS => $this->resourceConnection->getTableName(EntryTable::ADDRESS_TABLE)],
                sprintf('%s = %s.%s', $this->addressColumn(EntryTable::ADDRESS_ENTRY_ID), self::MAIL, EntryTable::ID),
                []
            )
            ->where(self::MAIL . '.' . EntryTable::ACTIVITY_ID . ' IS NOT NULL');
    }

    /**
     * A column of the address table, named through its alias
     *
     * @param string $column
     * @return string
     */
    private function addressColumn(string $column): string
    {
        return self::ADDRESS . '.' . $column;
    }
}
