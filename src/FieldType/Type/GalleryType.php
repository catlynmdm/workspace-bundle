<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\Asset;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Data\Hotspotimage;
use Catlyn\Model\DataObject\Data\ImageGallery;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Vezo\CatlynWorkspaceBundle\FieldType\AssetPresenter;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceMap;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\Filters;

/** Image galleries, stored in the query views as ",12,13," in name__images. Hotspots are kept as they are. */
class GalleryType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return ['imageGallery'];
    }

    public function getCapabilities(Data $definition): array
    {
        return ['grid' => true, 'sortable' => false, 'filterable' => true, 'editable' => true];
    }

    public function getQueryColumns(Data $definition): array
    {
        return [$definition->getName() . '__images'];
    }

    /** @return list<int> */
    public function toGridValue(array $row, Data $definition): mixed
    {
        $ids = explode(',', (string) ($row[$definition->getName() . '__images'] ?? ''));

        return array_values(array_map('intval', array_filter($ids, static fn (string $id): bool => (int) $id > 0)));
    }

    public function getReferences(mixed $value, Data $definition): array
    {
        return is_array($value) && $value ? ['asset' => array_values(array_filter($value, 'is_int'))] : [];
    }

    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed
    {
        return array_values(array_filter(array_map(static fn ($id) => is_int($id) ? $references->asset($id) : $id, (array) $value)));
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['presence'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        return Filters::presence($ctx, $definition->getName() . '__images', $filter);
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $gallery = $this->read($object, $definition, $locale);
        $out = [];
        foreach ($gallery instanceof ImageGallery ? $gallery->getItems() : [] as $item) {
            $image = $item?->getImage();
            if ($image instanceof Asset\Image) {
                $out[] = AssetPresenter::present($image);
            }
        }

        return $out;
    }

    /** Takes a list of asset ids (or {id}); hotspots and crops of images that stay are kept. */
    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $current = $this->read($object, $definition, $locale);
        $kept = [];
        foreach ($current instanceof ImageGallery ? $current->getItems() : [] as $item) {
            if ($item?->getImage()) {
                $kept[$item->getImage()->getId()] = $item;
            }
        }
        $items = [];
        foreach ((array) $value as $ref) {
            $id = is_array($ref) ? (int) ($ref['id'] ?? 0) : (int) $ref;
            if ($id > 0 && ($image = Asset\Image::getById($id))) {
                $items[] = $kept[$id] ?? new Hotspotimage($image);
            }
        }
        $this->write($object, $definition, new ImageGallery($items), $locale);
    }
}
