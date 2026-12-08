<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard;

use Catlyn\Model\DataObject\ClassDefinition;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Finds the relation a class uses for categories and maps categories to their top-level
 * ancestor (the highest parent of the same class), so any tree-shaped class works.
 */
class CategoryTree
{
    private const RELATION_TYPES = ['manyToOneRelation', 'manyToManyRelation', 'manyToManyObjectRelation'];

    public function __construct(private Connection $db)
    {
    }

    /** The named relation field, else one called like "categories", else the first object relation. */
    public function field(array $schema, ?string $name = null): ?array
    {
        $fields = array_filter(
            $schema['fields'],
            static fn (array $f) => in_array($f['type'], self::RELATION_TYPES, true) && ($f['relation']['objects'] ?? false) && !$f['localized']
        );
        if ($name) {
            return $fields[$name] ?? null;
        }
        foreach ($fields as $field) {
            if (preg_match('/categor|kategor/i', $field['name'] . ' ' . $field['title'])) {
                return $field;
            }
        }

        return $fields ? reset($fields) : null;
    }

    /** Class ids the relation points to; empty when it allows any class. */
    public function targetClassIds(array $field): array
    {
        $ids = [];
        foreach ($field['relation']['classes'] ?? [] as $name) {
            if ($class = ClassDefinition::getByName((string) $name)) {
                $ids[] = $class->getId();
            }
        }

        return $ids;
    }

    /** @return array<int, int> category id => top-level category id */
    public function topLevel(array $ids): array
    {
        $nodes = [];
        $todo = array_values(array_unique(array_map('intval', $ids)));
        // a few rounds, one per tree level
        while ($todo) {
            $rows = $this->db->fetchAllAssociative(
                'SELECT id, parentId, classId FROM objects WHERE id IN (?)',
                [$todo],
                [ArrayParameterType::INTEGER]
            );
            $todo = [];
            foreach ($rows as $row) {
                $nodes[(int) $row['id']] = [(int) $row['parentId'], $row['classId']];
                $parent = (int) $row['parentId'];
                if ($parent && !isset($nodes[$parent])) {
                    $todo[] = $parent;
                }
            }
            $todo = array_values(array_unique($todo));
        }

        $out = [];
        foreach ($ids as $id) {
            $current = (int) $id;
            while (isset($nodes[$current])) {
                [$parent, $classId] = $nodes[$current];
                if (!isset($nodes[$parent]) || $nodes[$parent][1] !== $classId) {
                    break;
                }
                $current = $parent;
            }
            $out[(int) $id] = $current;
        }

        return $out;
    }
}
