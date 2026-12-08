<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Config;

use Doctrine\DBAL\Connection;

/**
 * Stored per-class workspace configuration (what is shown, where and how).
 */
class ClassConfigRepository
{
    private const TABLE = 'catlyn_workspace_class_config';

    public function __construct(private Connection $db)
    {
    }

    public function find(string $classId): ?array
    {
        $json = $this->db->fetchOne('SELECT config FROM ' . self::TABLE . ' WHERE class_id = ?', [$classId]);

        return $json ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
    }

    /** @return array<string, array> class id => config */
    public function findAll(): array
    {
        $rows = $this->db->fetchAllKeyValue('SELECT class_id, config FROM ' . self::TABLE);

        return array_map(static fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $rows);
    }

    public function save(string $classId, array $config, ?int $userId = null): void
    {
        $this->db->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (class_id, config, modification_date, user_modification) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE config = VALUES(config), modification_date = VALUES(modification_date),
             user_modification = VALUES(user_modification)',
            [$classId, json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), time(), $userId]
        );
    }

    public function delete(string $classId): void
    {
        $this->db->delete(self::TABLE, ['class_id' => $classId]);
    }
}
