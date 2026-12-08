<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Report\ReportRepository;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/** Reports, in their own section of the sidebar. */
class ReportMenuProvider implements MenuProviderInterface
{
    public function __construct(private ReportRepository $reports)
    {
    }

    public function items(User $user): iterable
    {
        if (!$user->isAllowed(Permissions::REPORTS) && !$user->isAllowed(Permissions::MANAGE_REPORTS)) {
            return;
        }
        yield new MenuItem('reports', 'reports', 'nav.reports', path: '/reports', icon: 'report', order: 10, count: count($this->reports->all()));
    }
}
