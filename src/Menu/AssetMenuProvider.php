<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Doctrine\DBAL\Connection;
use Vezo\CatlynWorkspaceBundle\Controller\Api\AssetLibraryController;

/** The asset library, under Product management after the classes. */
class AssetMenuProvider implements MenuProviderInterface
{
    public function __construct(private Connection $db)
    {
    }

    public function items(User $user): iterable
    {
        if (!$user->isAllowed(AssetLibraryController::PERMISSION)) {
            return;
        }
        // like the class counts beside it, a plain total that ignores folder rights
        $count = (int) $this->db->fetchOne("SELECT COUNT(*) FROM assets WHERE type <> 'folder'");
        yield new MenuItem('assets', 'products', 'nav.assets', path: '/assets', icon: 'assets', order: 900, count: $count);
    }
}
