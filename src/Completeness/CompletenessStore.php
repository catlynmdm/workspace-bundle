<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Completeness;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;

class CompletenessStore
{
    public const TABLE = 'catlyn_workspace_completeness';
    private const BATCH = 200;

    public function __construct(
        private Connection $db,
        private CompletenessCalculator $calculator,
    ) {
    }

    public function update(Concrete $object): array
    {
        $rows = $this->calculator->calculate($object);
        if (!$rows && !$this->hasScores($object->getId())) {
            return [];
        }
        $this->db->transactional(function () use ($object, $rows) {
            $this->db->delete(self::TABLE, ['object_id' => $object->getId()]);
            foreach ($rows as $row) {
                $this->db->insert(self::TABLE, [
                    'object_id' => $object->getId(),
                    'channel' => $row['channel'],
                    'locale' => $row['locale'],
                    'class_id' => $object->getClassId(),
                    'score' => $row['score'],
                    'missing' => json_encode($row['missing']),
                    'updated' => time(),
                ]);
            }
        });

        return $rows;
    }

    public function remove(int $objectId): void
    {
        if ($this->hasScores($objectId)) {
            $this->db->delete(self::TABLE, ['object_id' => $objectId]);
        }
    }

    /** False as well when the table is missing (bundle not migrated yet). */
    private function hasScores(int $objectId): bool
    {
        try {
            return (bool) $this->db->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE object_id = ? LIMIT 1', [$objectId]);
        } catch (TableNotFoundException) {
            return false;
        }
    }

    /** @return list<array{channel: string, locale: string, score: int, missing: list<string>}> */
    public function forObject(int $objectId): array
    {
        return array_map(
            static fn (array $r) => ['channel' => $r['channel'], 'locale' => $r['locale'], 'score' => (int) $r['score'], 'missing' => json_decode($r['missing'], true) ?: []],
            $this->db->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' WHERE object_id = ?', [$objectId])
        );
    }

    public function count(DataObject\ClassDefinition $class): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM objects WHERE classId = ? AND type IN ('object', 'variant')", [$class->getId()]);
    }

    /** Recalculates every object of a class; $progress gets the number done after each batch. */
    public function rebuild(DataObject\ClassDefinition $class, ?callable $progress = null): int
    {
        $this->db->delete(self::TABLE, ['class_id' => $class->getId()]);
        $done = 0;
        $lastId = 0;
        while (true) {
            $ids = $this->db->fetchFirstColumn(
                "SELECT id FROM objects WHERE classId = ? AND type IN ('object', 'variant') AND id > ? ORDER BY id LIMIT " . self::BATCH,
                [$class->getId(), $lastId]
            );
            if (!$ids) {
                break;
            }
            foreach ($ids as $id) {
                $object = DataObject\Concrete::getById((int) $id, ['force' => true]);
                if ($object) {
                    $this->update($object);
                }
                $lastId = (int) $id;
                ++$done;
            }
            \Catlyn::collectGarbage();
            if ($progress) {
                $progress($done);
            }
        }

        return $done;
    }
}
