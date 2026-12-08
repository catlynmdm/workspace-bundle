<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\View;

use Doctrine\DBAL\Connection;

class ViewRepository
{
    private const TABLE = 'catlyn_workspace_view';
    private const DEFAULTS = 'catlyn_workspace_view_default';

    public function __construct(private Connection $db)
    {
    }

    /** @return list<array> */
    public function findByClass(string $classId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE class_id = ? ORDER BY name',
            [$classId]
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);

        return $row ? $this->hydrate($row) : null;
    }

    public function insert(string $classId, int $userId, string $name, array $state, array $roles, bool $classDefault): int
    {
        if ($classDefault) {
            $this->clearClassDefault($classId);
        }
        $this->db->insert(self::TABLE, [
            'class_id' => $classId,
            'user_id' => $userId,
            'name' => $name,
            'state' => json_encode($state, JSON_THROW_ON_ERROR),
            'shared_roles' => json_encode(array_values($roles)),
            'class_default' => (int) $classDefault,
            'creation_date' => time(),
            'modification_date' => time(),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(array $view): void
    {
        if ($view['classDefault']) {
            $this->clearClassDefault($view['classId'], $view['id']);
        }
        $this->db->update(self::TABLE, [
            'name' => $view['name'],
            'state' => json_encode($view['state'], JSON_THROW_ON_ERROR),
            'shared_roles' => json_encode(array_values($view['sharedRoles'])),
            'class_default' => (int) $view['classDefault'],
            'modification_date' => time(),
        ], ['id' => $view['id']]);
    }

    public function delete(int $id): void
    {
        $this->db->delete(self::DEFAULTS, ['view_id' => $id]);
        $this->db->delete(self::TABLE, ['id' => $id]);
    }

    public function getUserDefault(int $userId, string $classId): ?int
    {
        $id = $this->db->fetchOne(
            'SELECT view_id FROM ' . self::DEFAULTS . ' WHERE user_id = ? AND class_id = ?',
            [$userId, $classId]
        );

        return $id === false ? null : (int) $id;
    }

    public function setUserDefault(int $userId, string $classId, ?int $viewId): void
    {
        $this->db->delete(self::DEFAULTS, ['user_id' => $userId, 'class_id' => $classId]);
        if ($viewId) {
            $this->db->insert(self::DEFAULTS, ['user_id' => $userId, 'class_id' => $classId, 'view_id' => $viewId]);
        }
    }

    private function clearClassDefault(string $classId, ?int $except = null): void
    {
        $this->db->executeStatement(
            'UPDATE ' . self::TABLE . ' SET class_default = 0 WHERE class_id = ? AND id <> ?',
            [$classId, $except ?? 0]
        );
    }

    private function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'classId' => $row['class_id'],
            'userId' => (int) $row['user_id'],
            'name' => $row['name'],
            'state' => json_decode($row['state'], true) ?: [],
            'sharedRoles' => array_map('intval', json_decode($row['shared_roles'], true) ?: []),
            'classDefault' => (bool) $row['class_default'],
            'modificationDate' => (int) $row['modification_date'],
        ];
    }
}
