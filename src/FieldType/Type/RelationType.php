<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\Element\ElementInterface;
use Catlyn\Model\Element\Service as ElementService;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceMap;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\Filters;

/**
 * Relations as stored in the query views:
 * many-to-one in name__id/name__type, object-only lists as ",12,", mixed lists as ",object|12,".
 */
class RelationType extends AbstractFieldType
{
    private const OBJECT_LISTS = ['manyToManyObjectRelation', 'advancedManyToManyObjectRelation'];
    private const MIXED_LISTS = ['manyToManyRelation', 'advancedManyToManyRelation'];

    public function getTypes(): array
    {
        return ['manyToOneRelation', ...self::OBJECT_LISTS, ...self::MIXED_LISTS];
    }

    public function getCapabilities(Data $definition): array
    {
        // advanced relations carry per-relation metadata this UI cannot edit yet
        $advanced = str_starts_with($definition->getFieldtype(), 'advanced');

        return ['grid' => true, 'sortable' => false, 'filterable' => true, 'editable' => !$advanced];
    }

    public function describe(Data $definition): array
    {
        $objectsOnly = !in_array($definition->getFieldtype(), [...self::MIXED_LISTS, 'manyToOneRelation'], true);

        return [
            'multiple' => $definition->getFieldtype() !== 'manyToOneRelation',
            'objectsOnly' => $objectsOnly,
            'objects' => $objectsOnly || (method_exists($definition, 'getObjectsAllowed') && $definition->getObjectsAllowed()),
            // assets can be picked from the asset library
            'assets' => $assets = !$objectsOnly && method_exists($definition, 'getAssetsAllowed') && $definition->getAssetsAllowed(),
            'assetTypes' => $assets && method_exists($definition, 'getAssetTypes')
                ? array_values(array_filter(array_map(static fn ($t) => is_array($t) ? ($t['assetTypes'] ?? null) : $t, $definition->getAssetTypes() ?? [])))
                : [],
        ];
    }

    public function getQueryColumns(Data $definition): array
    {
        $name = $definition->getName();

        return $this->isSingle($definition) ? [$name . '__id', $name . '__type'] : [$name];
    }

    /** @return list<array{type: string, id: int}> */
    public function toGridValue(array $row, Data $definition): mixed
    {
        $name = $definition->getName();
        if ($this->isSingle($definition)) {
            $id = $row[$name . '__id'] ?? null;

            return $id ? [['type' => (string) ($row[$name . '__type'] ?? 'object'), 'id' => (int) $id]] : [];
        }

        $refs = [];
        foreach (array_filter(explode(',', (string) ($row[$name] ?? '')), static fn (string $v): bool => $v !== '') as $part) {
            [$type, $id] = str_contains($part, '|') ? explode('|', $part, 2) : ['object', $part];
            $refs[] = ['type' => $type, 'id' => (int) $id];
        }

        return $refs;
    }

    public function getReferences(mixed $value, Data $definition): array
    {
        $out = [];
        foreach ((array) $value as $ref) {
            if (in_array($ref['type'], ['object', 'asset'], true)) {
                $out[$ref['type']][] = $ref['id'];
            }
        }

        return $out;
    }

    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed
    {
        return array_map(static function (array $ref) use ($references) {
            $data = match ($ref['type']) {
                'object' => $references->object($ref['id']),
                'asset' => $references->asset($ref['id']),
                default => null,
            };

            return $ref + array_filter([
                'label' => $data['label'] ?? $data['filename'] ?? ('#' . $ref['id']),
                'path' => $data['path'] ?? null,
                // objects: enough to link to them and show their state
                'className' => $data['className'] ?? null,
                'identifier' => $data['identifier'] ?? null,
                'published' => $ref['type'] === 'object' && $data ? $data['published'] : null,
            ], static fn ($v) => $v !== null) + ['path' => null];
        }, (array) $value);
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['relation', 'presence'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        $name = $definition->getName();
        if ($widget === 'presence') {
            return Filters::presence($ctx, $this->isSingle($definition) ? $name . '__id' : $name, $filter);
        }

        $ids = array_map('intval', Filters::values($filter));
        if (!$ids) {
            return null;
        }
        if ($this->isSingle($definition)) {
            return '(' . $ctx->column($name . '__id') . ' IN (' . $ctx->listParam($ids, true) . ') AND '
                . $ctx->column($name . '__type') . " = 'object')";
        }

        return Filters::anyInList($ctx, $name, $ids, in_array($definition->getFieldtype(), self::MIXED_LISTS, true) ? 'object|' : '');
    }

    private function isSingle(Data $definition): bool
    {
        return $definition->getFieldtype() === 'manyToOneRelation';
    }

    /** References like the grid value; labels are filled in by resolveReferences. */
    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $data = $this->read($object, $definition, $locale);
        $refs = [];
        foreach (is_array($data) ? $data : [$data] as $item) {
            $element = is_object($item) && method_exists($item, 'getElement') ? $item->getElement() : $item;
            if ($element instanceof ElementInterface) {
                $refs[] = ['type' => ElementService::getElementType($element), 'id' => (int) $element->getId()];
            }
        }

        return $refs;
    }

    /** Takes a list of {type, id}; a plain id means an object. */
    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $refs = [];
        foreach ((array) $value as $ref) {
            $ref = is_array($ref) ? $ref : ['id' => $ref];
            if ((int) ($ref['id'] ?? 0) > 0) {
                $refs[] = ['id' => (int) $ref['id'], 'type' => (string) ($ref['type'] ?? 'object')];
            }
        }
        if ($this->isSingle($definition)) {
            parent::setDetailValue($object, $definition, $refs[0] ?? null, $locale);

            return;
        }
        parent::setDetailValue($object, $definition, $refs, $locale);
    }
}
