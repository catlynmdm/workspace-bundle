<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Service;
use Catlyn\Model\User;
use Doctrine\DBAL\Connection;

/** Copies of class definitions, taken before each change made in the workspace. */
final class ClassBackups
{
    private const KEEP = 50;

    public function __construct(private Connection $db)
    {
    }

    public function take(ClassDefinition $class, ?User $user, string $reason): int
    {
        $this->db->insert('catlyn_workspace_class_backup', [
            'class_id' => (string) $class->getId(),
            'class_name' => (string) $class->getName(),
            'created' => time(),
            'user_id' => $user?->getId(),
            'user_name' => $user?->getName(),
            'reason' => $reason,
            'definition' => json_encode(ClassDocument::export($class), JSON_THROW_ON_ERROR),
        ]);
        $id = (int) $this->db->lastInsertId();

        // keep the newest ones per class
        $cutoff = $this->db->fetchOne(
            'SELECT id FROM catlyn_workspace_class_backup WHERE class_id = ? ORDER BY id DESC LIMIT 1 OFFSET ' . self::KEEP,
            [(string) $class->getId()]
        );
        if ($cutoff !== false) {
            $this->db->executeStatement('DELETE FROM catlyn_workspace_class_backup WHERE class_id = ? AND id <= ?', [(string) $class->getId(), $cutoff]);
        }

        return $id;
    }

    /** @return list<array{id: int, date: string, user: ?string, reason: string, name: string}> */
    public function list(string $classId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, created, user_name, reason, class_name FROM catlyn_workspace_class_backup WHERE class_id = ? ORDER BY id DESC',
            [$classId]
        );

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'date' => date(DATE_ATOM, (int) $r['created']),
            'user' => $r['user_name'],
            'reason' => $r['reason'],
            'name' => $r['class_name'],
        ], $rows);
    }

    /** The stored document, or null when the backup does not belong to this class. */
    public function get(string $classId, int $id): ?array
    {
        $json = $this->db->fetchOne('SELECT definition FROM catlyn_workspace_class_backup WHERE id = ? AND class_id = ?', [$id, $classId]);

        return is_string($json) ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
    }

    /**
     * Classes that were deleted and not created again: the backup taken on delete.
     *
     * @return list<array{id: int, classId: string, name: string, date: string, user: ?string}>
     */
    public function deleted(): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT b.id, b.class_id, b.class_name, b.created, b.user_name FROM catlyn_workspace_class_backup b
             WHERE b.reason = 'delete'
               AND b.id = (SELECT MAX(x.id) FROM catlyn_workspace_class_backup x WHERE x.class_id = b.class_id)
             ORDER BY b.id DESC"
        );
        $live = array_map(static fn ($c) => (string) $c->getName(), (new ClassDefinition\Listing())->load());
        $out = [];
        foreach ($rows as $r) {
            if (in_array($r['class_name'], $live, true)) {
                continue;
            }
            $out[] = [
                'id' => (int) $r['id'],
                'classId' => (string) $r['class_id'],
                'name' => (string) $r['class_name'],
                'date' => date(DATE_ATOM, (int) $r['created']),
                'user' => $r['user_name'],
            ];
        }

        return $out;
    }

    /** @return array{classId: string, name: string, document: array}|null a delete backup */
    public function deletedOne(int $id): ?array
    {
        foreach ($this->deleted() as $row) {
            if ($row['id'] === $id) {
                $json = (string) $this->db->fetchOne('SELECT definition FROM catlyn_workspace_class_backup WHERE id = ?', [$id]);

                return ['classId' => $row['classId'], 'name' => $row['name'], 'document' => json_decode($json, true, 512, JSON_THROW_ON_ERROR)];
            }
        }

        return null;
    }

    /** Raw export JSON, as the classic admin writes it, for downloads. */
    public static function exportJson(ClassDefinition $class): string
    {
        return Service::generateClassDefinitionJson($class);
    }
}
