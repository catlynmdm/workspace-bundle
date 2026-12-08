<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

/** Field types that delegate to other types get the registry once it is built. */
interface RegistryAwareInterface
{
    public function setRegistry(FieldTypeRegistry $registry): void;
}
