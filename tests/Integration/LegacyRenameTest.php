<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Vezo\CatlynWorkspaceBundle\Database\LegacyRename;

/** Permission keys of the old vezo bundle move to the new names, on users and roles alike. */
final class LegacyRenameTest extends IntegrationTestCase
{
    public function testOldPermissionKeysAreRenamed(): void
    {
        $this->db->executeStatement('DELETE FROM users_permission_definitions WHERE `key` = ?', ['catlyn_workspace_export']);
        $this->db->executeStatement("INSERT INTO users_permission_definitions (`key`, `category`) VALUES ('vezo_pim_export', 'Product Workspace')");
        $user = $this->insert('user', 'objects, vezo_pim_workspace,vezo_pim_export');
        $role = $this->insert('role', 'vezo_pim_export,catlyn_workspace_export');

        self::assertTrue(LegacyRename::run($this->db));

        self::assertSame('objects,catlyn_workspace_access,catlyn_workspace_export', $this->permissions($user));
        // a role that already had the new key keeps it once
        self::assertSame('catlyn_workspace_export', $this->permissions($role));
        self::assertSame(0, $this->countSql("SELECT COUNT(*) FROM users_permission_definitions WHERE `key` LIKE 'vezo\\_pim\\_%'"));
        self::assertSame(1, $this->countSql("SELECT COUNT(*) FROM users_permission_definitions WHERE `key` = 'catlyn_workspace_export'"));

        self::assertFalse(LegacyRename::run($this->db), 'a second run finds nothing to do');
    }

    private function insert(string $type, string $permissions): int
    {
        $this->db->insert('users', [
            'parentId' => 0,
            'type' => $type,
            'name' => 'legacy-' . bin2hex(random_bytes(4)),
            'permissions' => $permissions,
        ]);

        return (int) $this->db->lastInsertId();
    }

    private function permissions(int $id): string
    {
        return (string) $this->db->fetchOne('SELECT permissions FROM users WHERE id = ?', [$id]);
    }
}
