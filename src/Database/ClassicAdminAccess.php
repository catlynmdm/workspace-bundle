<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Database;

use Doctrine\DBAL\Connection;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Adds the permission that guards /admin. The first time it appears, every existing
 * user and role gets it, so nobody loses the classic admin by installing the workspace.
 */
final class ClassicAdminAccess
{
    public const CATEGORY = 'Catlyn';

    /** @return bool whether the permission was new */
    public static function install(Connection $db): bool
    {
        $added = $db->executeStatement(
            'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
            [Permissions::CLASSIC_ADMIN, self::CATEGORY]
        ) > 0;
        if (!$added) {
            return false;
        }

        $rows = $db->fetchAllKeyValue("SELECT id, permissions FROM users WHERE id > 0 AND `type` IN ('user', 'role')");
        foreach ($rows as $id => $permissions) {
            $keys = array_filter(array_map('trim', explode(',', (string) $permissions)), static fn (string $k) => $k !== '');
            if (!in_array(Permissions::CLASSIC_ADMIN, $keys, true)) {
                $keys[] = Permissions::CLASSIC_ADMIN;
                $db->executeStatement('UPDATE users SET permissions = ? WHERE id = ?', [implode(',', $keys), $id]);
            }
        }

        return true;
    }
}
