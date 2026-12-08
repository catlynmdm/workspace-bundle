<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/**
 * A field that holds other fields (bricks, field collections, blocks, classification store).
 * Its schema config describes the inner fields; $prefix is the path for their names.
 */
interface ContainerFieldTypeInterface extends FieldTypeInterface
{
    public function describeContainer(Data $definition, FieldDescriber $describer, string $prefix): array;
}
