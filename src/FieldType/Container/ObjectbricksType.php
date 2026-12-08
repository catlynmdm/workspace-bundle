<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Objectbrick;
use Vezo\CatlynWorkspaceBundle\FieldType\NestedFilterInterface;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/** Object bricks: at most one brick per allowed type, each with its own fields. */
class ObjectbricksType extends AbstractContainerType implements NestedFilterInterface
{
    public function getTypes(): array
    {
        return ['objectbricks'];
    }

    public function describeContainer(Data $definition, FieldDescriber $describer, string $prefix): array
    {
        $types = [];
        foreach ($this->allowed($definition) as $key => $brick) {
            $tree = $describer->tree($brick->getLayoutDefinitions(), $prefix . $key . '.');
            $types[] = ['type' => $key, 'title' => $brick->getTitle() ?: $key] + $tree;
        }

        return ['types' => $types];
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $container = $this->read($object, $definition, $locale);
        $items = [];
        foreach (array_keys($this->allowed($definition)) as $key) {
            $brick = $container instanceof Objectbrick ? $container->get($key) : null;
            if ($brick instanceof Objectbrick\Data\AbstractData && !$brick->getDoDelete()) {
                $items[] = ['type' => $key, 'values' => $this->readValues($object, $brick, $this->definitionsFor($definition, $key), $locale)];
            }
        }

        return ['items' => $items];
    }

    /** Listed types are added or updated, missing ones are removed. */
    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $container = $this->read($object, $definition, $locale);
        if (!$container instanceof Objectbrick) {
            throw new \RuntimeException('Object bricks are not available here.');
        }
        $submitted = [];
        foreach ($this->items($value) as $item) {
            $submitted[(string) ($item['type'] ?? '')] = $item['values'] ?? [];
        }

        foreach (array_keys($this->allowed($definition)) as $key) {
            $brick = $container->get($key);
            if (array_key_exists($key, $submitted)) {
                if (!$brick instanceof Objectbrick\Data\AbstractData) {
                    $class = 'Catlyn\\Model\\DataObject\\Objectbrick\\Data\\' . ucfirst($key);
                    $brick = new $class($object);
                    $brick->setFieldname($definition->getName());
                    $container->set($key, $brick);
                }
                $brick->setDoDelete(false);
                $this->writeValues($object, $brick, $this->definitionsFor($definition, $key), $submitted[$key], $locale);
            } elseif ($brick instanceof Objectbrick\Data\AbstractData) {
                $brick->setDoDelete(true);
            }
        }
        $this->write($object, $definition, $container, $locale);
    }

    public function filterFields(Data $definition, FieldDescriber $describer): array
    {
        $out = [];
        foreach ($this->allowed($definition) as $key => $brick) {
            $group = ($definition->getTitle() ?: $definition->getName()) . ' › ' . ($brick->getTitle() ?: $key);
            foreach ($this->definitionsFor($definition, $key) as $name => [$fd, $localized]) {
                $path = $definition->getName() . '.' . $key . '.' . $name;
                if ($field = $this->filterField($fd, $localized, $path, $group, $describer)) {
                    $out[$path] = $field;
                }
            }
        }

        return $out;
    }

    /** Brick values sit in per-brick query tables; localized ones in a table per language. */
    public function buildNestedFilter(FilterContext $ctx, Data $definition, string $path, string $widget, array $filter, int|string $classId, string $locale): ?string
    {
        [$key, $name] = array_pad(explode('.', $path, 2), 2, '');
        if (!isset($this->allowed($definition)[$key])) {
            return null;
        }
        [$fd, $localized] = $this->definitionsFor($definition, $key)[$name] ?? [null, false];
        if (!$fd) {
            return null;
        }
        $a = FilterContext::alias();
        $condition = $this->innerCondition($ctx, $fd, $a, $widget, $filter);
        if ($condition === null) {
            return null;
        }

        if ($localized) {
            $table = $ctx->quote("object_brick_localized_query_{$key}_{$classId}_{$locale}");
            // the localized table has no fieldname; the store table tells which brick field owns the row
            $owner = $ctx->quote("object_brick_query_{$key}_{$classId}");
            $b = FilterContext::alias();

            return "EXISTS (SELECT 1 FROM $table $a JOIN $owner $b ON $b.id = $a.ooo_id AND $b.fieldname = "
                . $ctx->param($definition->getName()) . " WHERE $a.ooo_id = o.id AND $condition)";
        }

        $table = $ctx->quote("object_brick_query_{$key}_{$classId}");

        return "EXISTS (SELECT 1 FROM $table $a WHERE $a.id = o.id AND $a.fieldname = " . $ctx->param($definition->getName()) . " AND $condition)";
    }

    protected function definitionsFor(Data $definition, ?string $type): array
    {
        $brick = $type ? Objectbrick\Definition::getByKey($type) : null;

        return $brick ? FieldDescriber::definitions($brick->getLayoutDefinitions()) : [];
    }

    /** @return array<string, Objectbrick\Definition> */
    private function allowed(Data $definition): array
    {
        $out = [];
        foreach ($definition instanceof Data\Objectbricks ? $definition->getAllowedTypes() : [] as $key) {
            if ($brick = Objectbrick\Definition::getByKey($key)) {
                $out[$key] = $brick;
            }
        }

        return $out;
    }
}
