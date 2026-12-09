<?php
/**
 * Copyright (c) 2024-2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Setup\Patch\Data;

use Hryvinskyi\EmailLogger\Model\Migration\SettingsMigration;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * The email log's settings are copied from a group inside the "system" section to the module's own section
 */
class MoveSettingsToOwnSection implements DataPatchInterface
{
    /**
     * @param SettingsMigration $migration
     */
    public function __construct(private readonly SettingsMigration $migration)
    {
    }

    /**
     * Copy the settings
     *
     * @return $this
     */
    public function apply(): self
    {
        $this->migration->run();

        return $this;
    }

    /**
     * No patch has to run first
     *
     * @return list<string>
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * No other names
     *
     * @return list<string>
     */
    public function getAliases(): array
    {
        return [];
    }
}
