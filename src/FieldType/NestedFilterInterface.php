<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/**
 * A container whose inner fields can be filtered on. The inner fields show up in the schema's
 * "filterFields" under a path like "specs.Battery.capacity"; the container turns a filter on
 * such a path into an EXISTS subquery and lets the inner field's own type build the condition.
 */
interface NestedFilterInterface
{
    /** @return array<string, array> filter-only field descriptions keyed by path */
    public function filterFields(Data $definition, FieldDescriber $describer): array;

    /** $path is the part after the container's own name, e.g. "Battery.capacity". */
    public function buildNestedFilter(FilterContext $ctx, Data $definition, string $path, string $widget, array $filter, int|string $classId, string $locale): ?string;
}
