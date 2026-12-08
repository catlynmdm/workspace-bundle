<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\Filters;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

class SelectType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return ['select', 'country', 'language', 'gender'];
    }

    public function describe(Data $definition): array
    {
        return ['options' => OptionsHelper::options($definition)];
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['multiselect', 'select'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        if (($filter['is'] ?? null) === 'empty') {
            return Filters::presence($ctx, $definition->getName(), ['is' => 'no']);
        }

        return Filters::in($ctx, $definition->getName(), $filter);
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $this->write($object, $definition, is_scalar($value) && $value !== '' ? (string) $value : null, $locale);
    }
}
