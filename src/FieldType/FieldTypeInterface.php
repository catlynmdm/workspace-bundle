<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

/**
 * Maps one or more Catlyn data types to the workspace. Register your own by
 * implementing this interface in a service (autoconfigured) or tagging it
 * with "catlyn_workspace.field_type".
 */
interface FieldTypeInterface
{
    /** Catlyn field types handled, e.g. ['input']. */
    public function getTypes(): array;

    /** Type-specific schema details for the frontend (options, units, ...). */
    public function describe(Data $definition): array;

    /** What the UI may do with the field: grid, sortable, filterable, editable. */
    public function getCapabilities(Data $definition): array;

    /** Columns of the class query view needed to render a grid cell. */
    public function getQueryColumns(Data $definition): array;

    /** Raw view row values to the JSON value sent to the grid. */
    public function toGridValue(array $row, Data $definition): mixed;

    /** References to batch-load for a grid value: ['asset' => [ids], 'object' => [ids]]. */
    public function getReferences(mixed $value, Data $definition): array;

    /** Replace references with display data once they are batch-loaded. */
    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed;

    /** Filter widgets the field can use, the default first. Empty = not filterable. */
    public function getFilterWidgets(Data $definition): array;

    /** SQL condition for one filter value (see Query\Filters), or null to ignore it. */
    public function buildFilter(FilterContext $ctx, Data $definition, string $widget, array $filter): ?string;

    /** Query view columns matched by the quick search. */
    public function getSearchColumns(Data $definition): array;

    /** Value for the detail and edit pages, in the shape the frontend component for the type expects. */
    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed;

    /** Puts an edited value onto the object; saving happens afterwards, once for all fields. */
    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void;
}
