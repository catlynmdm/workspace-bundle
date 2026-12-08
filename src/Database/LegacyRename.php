<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Database;

use Doctrine\DBAL\Connection;

/**
 * Moves an install of the old vezo/pim-workspace-bundle over to the new names.
 * Safe to run more than once: it only touches what still has an old name.
 */
final class LegacyRename
{
    private const TABLES = [
        'class_config', 'view', 'view_default', 'channel', 'completeness_rule',
        'completeness', 'job', 'dashboard', 'object_source',
    ];

    public const PERMISSIONS = [
        'vezo_pim_workspace' => 'catlyn_workspace_access',
        'vezo_pim_configure_classes' => 'catlyn_workspace_configure_classes',
        'vezo_pim_manage_shared_views' => 'catlyn_workspace_manage_shared_views',
        'vezo_pim_bulk_edit' => 'catlyn_workspace_bulk_edit',
        'vezo_pim_export' => 'catlyn_workspace_export',
    ];

    private const OLD_BUNDLE = 'Vezo\\PimWorkspaceBundle\\VezoPimWorkspaceBundle';
    private const NEW_BUNDLE = 'Vezo\\CatlynWorkspaceBundle\\CatlynWorkspaceBundle';

    /** @return bool whether anything was renamed */
    public static function run(Connection $db): bool
    {
        $tables = array_map('strtolower', $db->createSchemaManager()->listTableNames());
        $renames = [];
        foreach (self::TABLES as $table) {
            if (in_array("vezo_pim_$table", $tables, true) && !in_array("catlyn_workspace_$table", $tables, true)) {
                $renames[] = "`vezo_pim_$table` TO `catlyn_workspace_$table`";
            }
        }
        if ($renames) {
            $db->executeStatement('RENAME TABLE ' . implode(', ', $renames));
        }

        $changed = $renames !== [];
        foreach (self::PERMISSIONS as $old => $new) {
            $changed = self::renamePermission($db, $old, $new) || $changed;
        }

        $changed = $db->executeStatement(
            "UPDATE IGNORE settings_store SET id = ? WHERE id = ? AND scope = 'catlyn'",
            ['BUNDLE_INSTALLED__' . self::NEW_BUNDLE, 'BUNDLE_INSTALLED__' . self::OLD_BUNDLE]
        ) > 0 || $changed;

        // the old migrations are part of the install now; their records would only confuse doctrine
        if (in_array('migration_versions', $tables, true)) {
            $db->executeStatement('DELETE FROM migration_versions WHERE version LIKE ?', ['Vezo\\\\PimWorkspaceBundle\\\\%']);
        }

        return $changed;
    }

    private static function renamePermission(Connection $db, string $old, string $new): bool
    {
        $exists = (bool) $db->fetchOne('SELECT 1 FROM users_permission_definitions WHERE `key` = ?', [$old]);
        if ($exists) {
            $db->executeStatement('UPDATE IGNORE users_permission_definitions SET `key` = ? WHERE `key` = ?', [$new, $old]);
            $db->executeStatement('DELETE FROM users_permission_definitions WHERE `key` = ?', [$old]);
        }

        // users.permissions is a comma separated list, for users and roles alike
        $rows = $db->fetchAllKeyValue(
            "SELECT id, permissions FROM users WHERE FIND_IN_SET(?, REPLACE(permissions, ' ', '')) > 0",
            [$old]
        );
        foreach ($rows as $id => $permissions) {
            $keys = array_map(static fn (string $k) => $k === $old ? $new : $k, array_map('trim', explode(',', (string) $permissions)));
            $db->executeStatement('UPDATE users SET permissions = ? WHERE id = ?', [implode(',', array_unique($keys)), $id]);
        }

        return $exists || $rows !== [];
    }
}
