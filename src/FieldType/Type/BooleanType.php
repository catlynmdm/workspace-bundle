<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\Filters;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

class BooleanType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return ['checkbox', 'booleanSelect'];
    }

    public function describe(Data $definition): array
    {
        $labels = [];
        if ($definition instanceof Data\BooleanSelect) {
            // the label properties are left uninitialised when never set
            $labels = (fn () => [
                'yes' => $this->yesLabel ?? null,
                'no' => $this->noLabel ?? null,
                'empty' => $this->emptyLabel ?? null,
            ])->call($definition);
        }

        return ['triState' => $definition instanceof Data\BooleanSelect, 'labels' => $labels];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        $value = $row[$definition->getName()] ?? null;
        if ($value === null) {
            return null;
        }
        // booleanSelect stores 1 / -1, checkbox 1 / 0
        return (int) $value === 1;
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['boolean'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        // booleanSelect stores "no" as -1, checkbox as 0
        return Filters::boolean($ctx, $definition->getName(), $filter, $definition instanceof Data\BooleanSelect ? [-1, 0] : [0]);
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $value = $this->read($object, $definition, $locale);

        return $value === null ? null : (bool) $value;
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        if ($definition instanceof Data\BooleanSelect) {
            $this->write($object, $definition, $value === null ? null : (bool) $value, $locale);

            return;
        }
        $this->write($object, $definition, (bool) $value, $locale);
    }
}
