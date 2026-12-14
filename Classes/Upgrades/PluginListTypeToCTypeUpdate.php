<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Upgrades;

use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Upgrades\AbstractListTypeToCTypeUpdate;

/**
 * Migrate the explorer plugin from list_type (TYPO3 13) to its own CType (TYPO3 14)
 */
#[UpgradeWizard('ameosFilemanager_pluginListTypeToCTypeUpdate')]
final class PluginListTypeToCTypeUpdate extends AbstractListTypeToCTypeUpdate
{
    /**
     * @return array<string, string>
     */
    protected function getListTypeToCTypeMapping(): array
    {
        return [
            'ameosfilemanager_fefilemanagerexplorer' => 'ameosfilemanager_fefilemanagerexplorer',
        ];
    }

    public function getTitle(): string
    {
        return 'File manager: migrate plugin to content element';
    }

    public function getDescription(): string
    {
        return 'Migrates the "File Manager > Explorer" plugin from list_type to its own CType.';
    }
}
