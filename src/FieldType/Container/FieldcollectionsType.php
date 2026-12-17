<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Fieldcollection;
use Vezo\CatlynWorkspaceBundle\FieldType\NestedFilterInterface;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/**
 * Field collections: an ordered list of items of the allowed types. Items keep their
 * original index so values in other languages survive an edit in one language.
 */
class FieldcollectionsType extends AbstractContainerType implements NestedFilterInterface
{
    public function getTypes(): array
    {
        return ['fieldcollections'];
    }

    public function describeContainer(Data $definition, FieldDescriber $describer, string $prefix): array
    {
        $types = [];
        foreach ($this->allowed($definition) as $key => $collection) {
            $tree = $describer->tree($collection->getLayoutDefinitions(), $prefix . $key . '.');
            $types[] = ['type' => $key, 'title' => $collection->getTitle() ?: $key] + $tree;
        }

        return [
            'types' => $types,
            'maxItems' => $definition instanceof Data\Fieldcollections ? ($definition->getMaxItems() ?: null) : null,
        ];
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $collection = $this->read($object, $definition, $locale);
        $items = [];
        foreach ($collection instanceof Fieldcollection ? $collection->getItems() : [] as $index => $item) {
            $items[] = [
                'type' => $item->getType(),
                'index' => $index,
                'values' => $this->readValues($object, $item, $this->definitionsFor($definition, $item->getType()), $locale),
            ];
        }

        return ['items' => $items];
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $collection = $this->read($object, $definition, $locale);
        $old = $collection instanceof Fieldcollection ? $collection->getItems() : [];
        $allowed = $this->allowed($definition);
        $max = $definition instanceof Data\Fieldcollections ? (int) $definition->getMaxItems() : 0;

        $items = [];
        foreach ($this->items($value) as $submitted) {
            $type = (string) ($submitted['type'] ?? '');
            if (!isset($allowed[$type])) {
                throw new \InvalidArgumentException($this->text('Type "%type%" is not allowed here.', ['%type%' => $type]));
            }
            $index = $submitted['index'] ?? null;
            $item = is_int($index) && isset($old[$index]) && $old[$index]->getType() === $type ? $old[$index] : null;
            if (!$item) {
                $class = 'Catlyn\\Model\\DataObject\\Fieldcollection\\Data\\' . ucfirst($type);
                $item = new $class();
            }
            $item->setFieldname($definition->getName());
            $item->setObject($object);
            $this->writeValues($object, $item, $this->definitionsFor($definition, $type), $submitted['values'] ?? [], $locale);
            $items[] = $item;
        }
        if ($max && count($items) > $max) {
            throw new \InvalidArgumentException($this->text('At most %max% items are allowed.', ['%max%' => $max]));
        }

        $this->write($object, $definition, new Fieldcollection($items, $definition->getName()), $locale);
    }

    public function filterFields(Data $definition, FieldDescriber $describer): array
    {
        $out = [];
        foreach ($this->allowed($definition) as $key => $collection) {
            $group = ($definition->getTitle() ?: $definition->getName()) . ' › ' . ($collection->getTitle() ?: $key);
            foreach ($this->definitionsFor($definition, $key) as $name => [$fd, $localized]) {
                $path = $definition->getName() . '.' . $key . '.' . $name;
                if ($field = $this->filterField($fd, $localized, $path, $group, $describer)) {
                    $out[$path] = $field;
                }
            }
        }

        return $out;
    }

    /** Matches objects where at least one item of the type satisfies the filter. */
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
        $field = $ctx->param($definition->getName());

        if ($localized) {
            $table = $ctx->quote("object_collection_{$key}_localized_{$classId}");

            return "EXISTS (SELECT 1 FROM $table $a WHERE $a.ooo_id = o.id AND $a.fieldname = $field AND $a.language = "
                . $ctx->param($locale) . " AND $condition)";
        }
        $table = $ctx->quote("object_collection_{$key}_{$classId}");

        return "EXISTS (SELECT 1 FROM $table $a WHERE $a.id = o.id AND $a.fieldname = $field AND $condition)";
    }

    protected function definitionsFor(Data $definition, ?string $type): array
    {
        $collection = $type ? Fieldcollection\Definition::getByKey($type) : null;

        return $collection ? FieldDescriber::definitions($collection->getLayoutDefinitions()) : [];
    }

    /** @return array<string, Fieldcollection\Definition> */
    private function allowed(Data $definition): array
    {
        $keys = $definition instanceof Data\Fieldcollections ? $definition->getAllowedTypes() : [];
        if (!$keys) {
            $keys = array_map(static fn ($d) => $d->getKey(), (new Fieldcollection\Definition\Listing())->load());
        }
        $out = [];
        foreach ($keys as $key) {
            if ($collection = Fieldcollection\Definition::getByKey($key)) {
                $out[$key] = $collection;
            }
        }

        return $out;
    }
}
