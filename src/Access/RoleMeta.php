<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Access;

use Doctrine\DBAL\Connection;

/** Description and lock flag of roles, which Catlyn's users table has no columns for. */
final class RoleMeta
{
    public function __construct(private Connection $db)
    {
    }

    /** @return array{description: string, locked: bool} */
    public function get(int $roleId): array
    {
        return $this->all()[$roleId] ?? ['description' => '', 'locked' => false];
    }

    /** @return array<int, array{description: string, locked: bool}> */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT role_id, description, locked FROM catlyn_workspace_role_meta') as $row) {
            $out[(int) $row['role_id']] = ['description' => (string) $row['description'], 'locked' => (bool) $row['locked']];
        }

        return $out;
    }

    public function save(int $roleId, string $description, bool $locked): void
    {
        $this->db->executeStatement(
            'INSERT INTO catlyn_workspace_role_meta (role_id, description, locked) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE description = VALUES(description), locked = VALUES(locked)',
            [$roleId, $description, (int) $locked]
        );
    }

    public function delete(int $roleId): void
    {
        $this->db->delete('catlyn_workspace_role_meta', ['role_id' => $roleId]);
    }
}
