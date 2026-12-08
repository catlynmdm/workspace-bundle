<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Catlyn\Tool;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

/**
 * Display labels for referenced objects: the title column configured for the
 * target class, falling back to the object key. Two queries per class at most.
 */
class ObjectLabelResolver
{
    public function __construct(
        private Connection $db,
        private SchemaProvider $schemas,
        private ClassConfigProvider $configs,
    ) {
    }

    /** @return array<int, array{id: int, label: string, key: string, path: string, classId: ?string, className: ?string, published: bool, identifier: ?string}> */
    public function resolve(array $ids, ?string $locale): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT id, `key`, path, classId, className, published FROM objects WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER]
        );

        $out = [];
        $byClass = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'label' => (string) $row['key'],
                'key' => (string) $row['key'],
                'path' => $row['path'] . $row['key'],
                'classId' => $row['classId'],
                'className' => $row['className'] ?: null,
                'published' => (bool) $row['published'],
                'identifier' => null,
            ];
            if ($row['classId']) {
                $byClass[$row['classId']][] = (int) $row['id'];
            }
        }

        foreach ($byClass as $classId => $classIds) {
            foreach ($this->texts((string) $classId, $classIds, $locale) as $id => $row) {
                if (($row['label'] ?? '') !== '') {
                    $out[$id]['label'] = (string) $row['label'];
                }
                if (($row['identifier'] ?? '') !== '') {
                    $out[$id]['identifier'] = (string) $row['identifier'];
                }
            }
        }

        return $out;
    }

    /** Title and identifier columns as configured for the target class's grid, when they are plain text. */
    private function texts(string $classId, array $ids, ?string $locale): array
    {
        $schema = $this->schemas->getByName($classId);
        if (!$schema) {
            return [];
        }
        $grid = $this->configs->get($schema)['grid'];
        $columns = [];
        foreach (['label' => $grid['titleField'] ?? null, 'identifier' => $grid['identifierField'] ?? null] as $alias => $name) {
            if ($name && ($schema['fields'][$name]['type'] ?? null) === 'input') {
                $columns[] = \Catlyn\Db\Helper::quoteIdentifier($this->db, $name) . ' AS ' . $alias;
            }
        }
        if (!$columns) {
            return [];
        }

        $valid = Tool::getValidLanguages();
        $locale = in_array($locale, $valid, true) ? $locale : ($valid[0] ?? 'en');
        $view = $schema['class']['hasLocalizedFields'] ? "object_localized_{$classId}_{$locale}" : "object_{$classId}";

        return $this->db->fetchAllAssociativeIndexed(
            sprintf('SELECT id, %s FROM %s WHERE id IN (?)', implode(', ', $columns), \Catlyn\Db\Helper::quoteIdentifier($this->db, $view)),
            [$ids],
            [ArrayParameterType::INTEGER]
        );
    }
}
