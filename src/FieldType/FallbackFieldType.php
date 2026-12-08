<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;

/**
 * Used for any type without a registered handler. The UI shows it read-only
 * with a link to the classic admin, so unknown types never break the workspace.
 */
final class FallbackFieldType extends AbstractFieldType
{
    public function getTypes(): array
    {
        return [];
    }

    public function getCapabilities(Data $definition): array
    {
        return ['grid' => false, 'sortable' => false, 'filterable' => false, 'editable' => false];
    }

    public function getQueryColumns(Data $definition): array
    {
        return [];
    }

    public function toGridValue(array $row, Data $definition): mixed
    {
        return null;
    }
}
