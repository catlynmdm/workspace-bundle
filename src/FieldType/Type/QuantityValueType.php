<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\QuantityValue\Unit;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\Filters;

class QuantityValueType extends AbstractFieldType
{
    /** @var array<string, ?string> unit id => abbreviation */
    private array $units = [];

    public function getTypes(): array
    {
        return ['quantityValue', 'inputQuantityValue'];
    }

    public function describe(Data $definition): array
    {
        return [
            'decimalPrecision' => method_exists($definition, 'getDecimalPrecision') ? $definition->getDecimalPrecision() : null,
            'numeric' => $definition instanceof Data\QuantityValue,
            'units' => $this->units($definition),
        ];
    }

    public function getQueryColumns(Data $definition): array
    {
        return [$definition->getName() . '__value', $definition->getName() . '__unit'];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        $value = $row[$definition->getName() . '__value'] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        $unit = $row[$definition->getName() . '__unit'] ?? null;

        return [
            'value' => is_numeric($value) ? $value + 0 : $value,
            'unit' => $unit ? $this->unit((string) $unit) : null,
        ];
    }

    public function getFilterWidgets(Data $definition): array
    {
        return $definition instanceof Data\QuantityValue ? ['range'] : ['text'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        $column = $definition->getName() . '__value';

        return $widget === 'text' ? Filters::text($ctx, $column, $filter) : Filters::range($ctx, $column, $filter);
    }

    private function units(Data $definition): array
    {
        $ids = method_exists($definition, 'getValidUnits') ? ($definition->getValidUnits() ?: []) : [];
        if (!$ids) {
            $ids = array_map(static fn (Unit $u) => $u->getId(), (new Unit\Listing())->load());
        }

        return array_values(array_filter(array_map(
            fn ($id) => ($label = $this->unit((string) $id)) ? ['value' => (string) $id, 'label' => $label] : null,
            $ids
        )));
    }

    private function unit(string $id): ?string
    {
        if (!array_key_exists($id, $this->units)) {
            $unit = Unit::getById($id);
            $this->units[$id] = $unit ? ($unit->getAbbreviation() ?: $unit->getLongname()) : null;
        }

        return $this->units[$id];
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $q = $this->read($object, $definition, $locale);
        if (!$q || ($q->getValue() === null && !$q->getUnitId())) {
            return null;
        }

        return ['value' => $q->getValue(), 'unit' => $q->getUnitId() ? (string) $q->getUnitId() : null];
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $value = is_array($value) ? $value : [];
        $amount = $value['value'] ?? null;
        if (($amount === null || $amount === '') && empty($value['unit'])) {
            $this->write($object, $definition, null, $locale);

            return;
        }
        parent::setDetailValue($object, $definition, ['value' => $amount, 'unit' => $value['unit'] ?? null], $locale);
    }
}
