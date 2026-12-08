<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Access\AccessRules;

/** Users and Roles & permissions, under Administration. */
class AccessMenuProvider implements MenuProviderInterface
{
    public function items(User $user): iterable
    {
        yield new MenuItem('users', 'administration', 'nav.users', path: '/users', icon: 'users', permission: AccessRules::MANAGE, order: 10);
        yield new MenuItem('roles', 'administration', 'nav.roles', path: '/roles', icon: 'roles', permission: AccessRules::MANAGE, order: 20);
    }
}
