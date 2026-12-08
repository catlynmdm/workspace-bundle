<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;

/**
 * Bundles add sidebar entries by implementing this; autoconfigure tags the service.
 * Sections: overview, products, integrations, administration, configuration, or your own.
 */
interface MenuProviderInterface
{
    /** @return iterable<MenuItem> */
    public function items(User $user): iterable;
}
