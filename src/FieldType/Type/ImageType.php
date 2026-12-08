<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Vezo\CatlynWorkspaceBundle\FieldType\AssetPresenter;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\Filters;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceMap;

class ImageType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return ['image'];
    }

    public function getCapabilities(Data $definition): array
    {
        return ['grid' => true, 'sortable' => false, 'filterable' => true, 'editable' => true];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        $id = $row[$definition->getName()] ?? null;

        return $id ? (int) $id : null;
    }

    public function getReferences(mixed $value, Data $definition): array
    {
        return is_int($value) ? ['asset' => [$value]] : [];
    }

    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed
    {
        return is_int($value) ? $references->asset($value) : $value;
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['presence'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        return Filters::presence($ctx, $definition->getName(), $filter);
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $image = $this->read($object, $definition, $locale);

        return $image instanceof Asset\Image ? AssetPresenter::present($image) : null;
    }

    /** Takes the asset id or null. */
    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $id = is_array($value) ? (int) ($value['id'] ?? 0) : (int) $value;
        $this->write($object, $definition, $id > 0 ? Asset\Image::getById($id) : null, $locale);
    }
}
