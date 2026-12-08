<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

abstract class AbstractFieldType implements FieldTypeInterface
{
    /** Holders that reads and writes currently go to instead of the object (see within()). */
    private static array $holders = [];

    /**
     * Runs $fn with read()/write() pointed at $holder: a brick, a field collection item,
     * a block row or a classification store key. Anything with get()/set() like an object works.
     */
    public static function within(object $holder, callable $fn): mixed
    {
        self::$holders[] = $holder;
        try {
            return $fn();
        } finally {
            array_pop(self::$holders);
        }
    }

    public function describe(Data $definition): array
    {
        return [];
    }

    public function getCapabilities(Data $definition): array
    {
        return ['grid' => true, 'sortable' => true, 'filterable' => (bool) $this->getFilterWidgets($definition), 'editable' => true];
    }

    public function getQueryColumns(Data $definition): array
    {
        return [$definition->getName()];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        return $row[$definition->getName()] ?? null;
    }

    public function getReferences(mixed $value, Data $definition): array
    {
        return [];
    }

    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed
    {
        return $value;
    }

    public function getFilterWidgets(Data $definition): array
    {
        return [];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        return null;
    }

    public function getSearchColumns(Data $definition): array
    {
        return [];
    }

    /**
     * Defaults go through the data type's own editmode conversion, the same one the
     * classic admin uses, so simple types work without extra code.
     */
    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        return $definition->getDataForEditmode($this->read($object, $definition, $locale), $object, ['language' => $locale]);
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $this->write($object, $definition, $definition->getDataFromEditmode($value, $object, ['language' => $locale]), $locale);
    }

    protected function read(Concrete $object, Data $definition, ?string $locale): mixed
    {
        return (end(self::$holders) ?: $object)->get($definition->getName(), $locale);
    }

    protected function write(Concrete $object, Data $definition, mixed $data, ?string $locale): void
    {
        (end(self::$holders) ?: $object)->set($definition->getName(), $data, $locale);
    }
}
