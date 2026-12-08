<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\Filters;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

class DateType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return ['date', 'datetime'];
    }

    public function describe(Data $definition): array
    {
        return ['withTime' => $definition instanceof Data\Datetime];
    }

    /** Sent as an ISO 8601 string; the UI formats it for the user's locale. */
    public function toGridValue(array $row, Data $definition): mixed
    {
        $value = $row[$definition->getName()] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        $ts = is_numeric($value) ? (int) $value : strtotime((string) $value);

        return $ts === false ? null : date(DATE_ATOM, $ts);
    }

    public function getFilterWidgets(Data $definition): array
    {
        return ['daterange'];
    }

    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string
    {
        return Filters::dateRange($ctx, $definition->getName(), $filter);
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $value = $this->read($object, $definition, $locale);

        return $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : null;
    }

    /** Accepts Y-m-d or a full ISO 8601 string. */
    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        if (!is_string($value) || trim($value) === '') {
            $this->write($object, $definition, null, $locale);

            return;
        }
        $this->write($object, $definition, \Carbon\Carbon::parse($value), $locale);
    }
}
