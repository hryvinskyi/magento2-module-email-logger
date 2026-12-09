<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Migration;

use Hryvinskyi\EmailLogger\Model\Config;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * Copies the email log's settings from the group they had inside the "system" section to the module's own section
 *
 * Every stored value of an old path, in every scope and scope id, is copied to its new path with the same scope and
 * scope id; a value already stored at the new path for that scope is left as it is. The old rows stay: this version
 * never reads them, and the version before reads only them, so code taken back to it keeps logging as it was set.
 * The configuration is then reloaded, so whatever runs next in the same process reads the copied values. An
 * installation without the old settings gets nothing written.
 */
class SettingsMigration
{
    private const string CONFIG_TABLE = 'core_config_data';

    /**
     * Old path => new path
     */
    private const array PATHS = [
        'system/hryvinskyi_email_log/email_logging_enabled' => Config::XML_PATH_ENABLED,
        'system/hryvinskyi_email_log/logging_errors_enabled' => Config::XML_PATH_LOG_FAILURES,
        'system/hryvinskyi_email_log/save_email_content_enabled' => Config::XML_PATH_SAVE_CONTENT,
        'system/hryvinskyi_email_log/email_log_sent_ttl' => Config::XML_PATH_SENT_DAYS,
        'system/hryvinskyi_email_log/email_log_failed_ttl' => Config::XML_PATH_FAILED_DAYS,
    ];

    /**
     * @param ResourceConnection $resourceConnection
     * @param ReinitableConfigInterface $config
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly ReinitableConfigInterface $config
    ) {
    }

    /**
     * Copy the settings to their new paths and reload the configuration
     *
     * @return void
     */
    public function run(): void
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName(self::CONFIG_TABLE);
        $oldRows = $this->rows(array_keys(self::PATHS));
        if ($oldRows === []) {
            return;
        }

        $present = [];
        foreach ($this->rows(array_values(self::PATHS)) as $row) {
            $present[$this->key($row['scope'], $row['scope_id'], $row['path'])] = true;
        }

        $moved = [];
        foreach ($oldRows as $row) {
            $path = self::PATHS[$row['path']] ?? null;
            if ($path === null || isset($present[$this->key($row['scope'], $row['scope_id'], $path)])) {
                continue;
            }
            $present[$this->key($row['scope'], $row['scope_id'], $path)] = true;
            $moved[] = [
                'scope' => $row['scope'],
                'scope_id' => $row['scope_id'],
                'path' => $path,
                'value' => $row['value'],
            ];
        }

        if ($moved !== []) {
            $connection->insertMultiple($table, $moved);
        }
        $this->config->reinit();
    }

    /**
     * The stored rows of the paths, in every scope
     *
     * @param list<string> $paths
     * @return list<array{scope: string, scope_id: int, path: string, value: string|null}>
     */
    private function rows(array $paths): array
    {
        $connection = $this->resourceConnection->getConnection();
        $rows = [];
        /** @var array<string, mixed> $row */
        foreach ($connection->fetchAll(
            $connection->select()
                ->from(
                    $this->resourceConnection->getTableName(self::CONFIG_TABLE),
                    ['scope', 'scope_id', 'path', 'value']
                )
                ->where('path IN (?)', $paths)
                ->order('config_id ASC')
        ) as $row) {
            $value = $row['value'] ?? null;
            $rows[] = [
                'scope' => is_scalar($row['scope'] ?? null) ? (string) $row['scope'] : '',
                'scope_id' => is_numeric($row['scope_id'] ?? null) ? (int) $row['scope_id'] : 0,
                'path' => is_scalar($row['path'] ?? null) ? (string) $row['path'] : '',
                'value' => is_scalar($value) ? (string) $value : null,
            ];
        }

        return $rows;
    }

    /**
     * What identifies a stored setting
     *
     * @param string $scope
     * @param int $scopeId
     * @param string $path
     * @return string
     */
    private function key(string $scope, int $scopeId, string $path): string
    {
        return $scope . '|' . $scopeId . '|' . $path;
    }
}
