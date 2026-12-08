<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Preference;

use Doctrine\DBAL\Connection;

/** Small per-user settings of the workspace: sidebar state, last page and the like. */
class PreferenceRepository
{
    /** Names the UI may write. Anything else is refused, so the table can't become a dumping ground. */
    public const NAMES = ['sidebar', 'lastPath', 'uiLanguage', 'startPage'];

    public function __construct(private Connection $db)
    {
    }

    /** @return array<string, mixed> */
    public function all(int $userId): array
    {
        $rows = $this->db->fetchAllKeyValue('SELECT name, value FROM catlyn_workspace_preference WHERE user_id = ?', [$userId]);

        return array_map(static fn ($v) => json_decode((string) $v, true), $rows);
    }

    public function get(int $userId, string $name): mixed
    {
        $value = $this->db->fetchOne('SELECT value FROM catlyn_workspace_preference WHERE user_id = ? AND name = ?', [$userId, $name]);

        return $value === false ? null : json_decode((string) $value, true);
    }

    public function set(int $userId, string $name, mixed $value): void
    {
        if ($value === null) {
            $this->db->executeStatement('DELETE FROM catlyn_workspace_preference WHERE user_id = ? AND name = ?', [$userId, $name]);

            return;
        }
        $this->db->executeStatement(
            'INSERT INTO catlyn_workspace_preference (user_id, name, value) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$userId, $name, json_encode($value, JSON_THROW_ON_ERROR)]
        );
    }
}
