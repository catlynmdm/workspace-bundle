<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Contracts\Service\Attribute\Required;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Vezo\CatlynWorkspaceBundle\FieldType\ContainerFieldTypeInterface;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceMap;
use Vezo\CatlynWorkspaceBundle\FieldType\RegistryAwareInterface;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/**
 * Shared code for fields that hold other fields. Inner values are read and written by the
 * inner fields' own types, pointed at the item via AbstractFieldType::within().
 * Values look like {items: [{type?, index?, values: {field: value}}]}.
 */
abstract class AbstractContainerType extends AbstractFieldType implements ContainerFieldTypeInterface, RegistryAwareInterface
{
    protected FieldTypeRegistry $registry;

    private ?UiTranslator $i18n = null;

    public function setRegistry(FieldTypeRegistry $registry): void
    {
        $this->registry = $registry;
    }

    #[Required]
    public function setUiTranslator(UiTranslator $i18n): void
    {
        $this->i18n = $i18n;
    }

    /** A message with placeholders in the interface language; English where the type was built by hand. */
    protected function text(string $message, array $params): string
    {
        return $this->i18n?->trans($message, $params) ?? strtr($message, array_map('strval', $params));
    }

    public function getCapabilities(Data $definition): array
    {
        // whole-value bulk edits would drop items, groups and other languages
        return ['grid' => false, 'sortable' => false, 'filterable' => false, 'editable' => true, 'bulkEditable' => false];
    }

    public function getQueryColumns(Data $definition): array
    {
        return [];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        return null;
    }

    public function getFilterWidgets(Data $definition): array
    {
        return [];
    }

    /** Inner definitions of one item type, as FieldDescriber::definitions() returns them. */
    abstract protected function definitionsFor(Data $definition, ?string $type): array;

    public function getReferences(mixed $value, Data $definition): array
    {
        $refs = [];
        foreach ($value['items'] ?? [] as $item) {
            foreach ($this->definitionsFor($definition, $item['type'] ?? null) as $name => [$fd]) {
                if (!array_key_exists($name, $item['values'] ?? [])) {
                    continue;
                }
                foreach ($this->registry->get($fd)->getReferences($item['values'][$name], $fd) as $kind => $ids) {
                    $refs[$kind] = array_merge($refs[$kind] ?? [], $ids);
                }
            }
        }

        return $refs;
    }

    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed
    {
        foreach ($value['items'] ?? [] as $i => $item) {
            foreach ($this->definitionsFor($definition, $item['type'] ?? null) as $name => [$fd]) {
                if (array_key_exists($name, $item['values'] ?? [])) {
                    $value['items'][$i]['values'][$name] = $this->registry->get($fd)->resolveReferences($item['values'][$name], $fd, $references);
                }
            }
        }

        return $value;
    }

    protected function readValues(Concrete $object, object $holder, array $definitions, ?string $locale): array
    {
        return self::within($holder, function () use ($object, $definitions, $locale) {
            $values = [];
            foreach ($definitions as $name => [$fd]) {
                if ($this->registry->isSupported($fd) && !$fd->getInvisible()) {
                    $values[$name] = $this->registry->get($fd)->getDetailValue($object, $fd, $locale);
                }
            }

            return $values;
        });
    }

    /** Only known, supported and editable inner fields are written; the rest is ignored. */
    protected function writeValues(Concrete $object, object $holder, array $definitions, mixed $values, ?string $locale): void
    {
        if (!is_array($values)) {
            return;
        }
        self::within($holder, function () use ($object, $definitions, $values, $locale) {
            foreach ($values as $name => $value) {
                [$fd] = $definitions[$name] ?? [null];
                if (!$fd || !$this->registry->isSupported($fd) || $fd->getNoteditable() || $fd->getInvisible()) {
                    continue;
                }
                $type = $this->registry->get($fd);
                if (!empty($type->getCapabilities($fd)['editable'])) {
                    $type->setDetailValue($object, $fd, $value, $locale);
                }
            }
        });
    }

    /**
     * Filter-only description of an inner field, or null when it can't be filtered inside a
     * container. Relations are left out: in collections and the classification store they
     * live in the relations table, not in a column.
     */
    protected function filterField(Data $fd, bool $localized, string $path, string $group, FieldDescriber $describer): ?array
    {
        if (!$this->registry->isSupported($fd) || $fd instanceof Data\Relations\AbstractRelations || $fd->getInvisible()) {
            return null;
        }
        $type = $this->registry->get($fd);
        if (empty($type->getCapabilities($fd)['filterable']) || !$type->getFilterWidgets($fd)) {
            return null;
        }
        $field = $describer->field($fd, $localized);
        $field['name'] = $path;
        $field['group'] = $group;
        $field['nested'] = true;
        $field['capabilities'] = ['grid' => false, 'sortable' => false, 'filterable' => true, 'editable' => false, 'searchable' => false];

        return $field;
    }

    /** The inner type's condition against a subquery alias, or null for an empty filter. */
    protected function innerCondition(FilterContext $ctx, Data $fd, string $alias, string $widget, array $filter, ?\Closure $columns = null): ?string
    {
        $inner = $ctx->withAlias($alias);
        if ($columns) {
            $inner = $inner->withColumns($columns);
        }

        return $this->registry->get($fd)->buildFilter($inner, $fd, $widget, $filter);
    }

    /** Submitted items, keeping only arrays. */
    protected function items(mixed $value): array
    {
        return array_values(array_filter(is_array($value) ? (array) ($value['items'] ?? []) : [], 'is_array'));
    }
}
