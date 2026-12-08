<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Schema;

use Catlyn\Model\DataObject\ClassDefinition;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Cached schema per class. The entry is dropped when the class is saved (see ClassDefinitionSubscriber)
 * and also ignored if the class modification date no longer matches.
 */
class SchemaProvider
{
    private array $memory = [];

    public function __construct(
        private SchemaBuilder $builder,
        private CacheItemPoolInterface $cacheApp,
    ) {
    }

    public function get(ClassDefinition $class): array
    {
        $id = $class->getId();
        if (isset($this->memory[$id])) {
            return $this->memory[$id];
        }

        $item = $this->cacheApp->getItem(self::key($id));
        $cached = $item->isHit() ? $item->get() : null;
        if (!is_array($cached) || ($cached['class']['modificationDate'] ?? null) !== $class->getModificationDate()) {
            $cached = $this->builder->build($class);
            $item->set($cached);
            $this->cacheApp->save($item);
        }

        return $this->memory[$id] = $cached;
    }

    public function getByName(string $classNameOrId): ?array
    {
        $class = ClassDefinition::getByName($classNameOrId) ?? ClassDefinition::getById($classNameOrId);

        return $class ? $this->get($class) : null;
    }

    public function invalidate(string $classId): void
    {
        unset($this->memory[$classId]);
        $this->cacheApp->deleteItem(self::key($classId));
    }

    private static function key(string $classId): string
    {
        return 'catlyn_workspace_schema_' . SchemaBuilder::FORMAT . '_' . preg_replace('/[^A-Za-z0-9_]/', '_', $classId);
    }
}
