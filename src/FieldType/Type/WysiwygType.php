<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\Filters;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

class WysiwygType extends AbstractFieldType
{
    private const PREVIEW_LENGTH = 200;

    public function getTypes(): array
    {
        return ['wysiwyg'];
    }

    public function getCapabilities(Data $definition): array
    {
        return ['grid' => true, 'sortable' => false, 'filterable' => true, 'editable' => true];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        $html = $row[$definition->getName()] ?? null;
        if ($html === null || $html === '') {
            return null;
        }
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));

        return mb_strimwidth($text, 0, self::PREVIEW_LENGTH, '…');
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['text'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        // exact match on HTML is meaningless, so only contains/empty
        $op = in_array($filter['op'] ?? '', ['empty', 'notEmpty'], true) ? $filter['op'] : 'contains';

        return Filters::text($ctx, $definition->getName(), ['op' => $op] + $filter);
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $value = is_string($value) ? trim($value) : null;
        $this->write($object, $definition, $value === '' ? null : $value, $locale);
    }
}
