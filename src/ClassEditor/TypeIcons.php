<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Vezo\CatlynWorkspaceBundle\Icons\CatlynIcons;

/** The icon the class editor shows for each field and layout type, from Catlyn's icon set. */
final class TypeIcons
{
    public function for(string $type): string
    {
        return CatlynIcons::forType($type);
    }
}
