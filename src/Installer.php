<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle;

use Catlyn\Db;
use Catlyn\Extension\Bundle\Installer\SettingsStoreAwareInstaller;
use Vezo\CatlynWorkspaceBundle\Database\ClassicAdminAccess;
use Vezo\CatlynWorkspaceBundle\Database\LegacyRename;
use Vezo\CatlynWorkspaceBundle\Database\Tables;
use Vezo\CatlynWorkspaceBundle\Migrations\Version20261220000000;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

class Installer extends SettingsStoreAwareInstaller
{
    /** Migrations up to this one are covered by install(); newer ones run via doctrine:migrations:migrate. */
    public function getLastMigrationVersionClassName(): ?string
    {
        return Version20261220000000::class;
    }

    public function install(): void
    {
        $db = Db::get();
        // an install of the old vezo bundle keeps its data under the new names
        LegacyRename::run($db);
        foreach ([...Tables::CREATE, ...Tables::CREATE_ACCOUNT, ...Tables::CREATE_ACCESS, ...Tables::CREATE_CLASS_EDITOR, ...Tables::CREATE_APPS, ...Tables::CREATE_SHARES] as $sql) {
            $db->executeStatement($sql);
        }
        ClassicAdminAccess::install($db);

        foreach (Permissions::ALL as $key) {
            $db->executeStatement(
                'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
                [$key, Permissions::CATEGORY]
            );
        }

        parent::install();
    }

    public function uninstall(): void
    {
        $db = Db::get();
        foreach (Tables::DROP as $sql) {
            $db->executeStatement($sql);
        }
        foreach (Permissions::ALL as $key) {
            $db->executeStatement('DELETE FROM users_permission_definitions WHERE `key` = ?', [$key]);
        }

        parent::uninstall();
    }

    public function needsReloadAfterInstall(): bool
    {
        return true;
    }
}
