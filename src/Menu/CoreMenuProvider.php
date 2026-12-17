<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Doctrine\DBAL\Connection;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigRepository;
use Vezo\CatlynWorkspaceBundle\I18n\DataModelLabels;
use Vezo\CatlynWorkspaceBundle\Query\ObjectWorkspaces;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/** The workspace's own entries: dashboard, one entry per data class, settings. */
class CoreMenuProvider implements MenuProviderInterface
{
    public function __construct(private Connection $db, private ClassConfigRepository $configs, private ?DataModelLabels $labels = null)
    {
    }

    public function items(User $user): iterable
    {
        yield new MenuItem('dashboard', 'overview', 'nav.dashboard', path: '/', icon: 'dashboard', order: 0);

        if ($user->isAllowed('objects')) {
            // counted like the grid does, so a user limited to some folders sees their own numbers
            $qb = $this->db->createQueryBuilder()->select('o.classId', 'COUNT(*)')->from('objects', 'o')
                ->where("o.type IN ('object', 'variant')")->groupBy('o.classId');
            if ($condition = ObjectWorkspaces::condition($user, $qb, $this->db)) {
                $qb->andWhere($condition);
            }
            $counts = $qb->fetchAllKeyValue();
            $configs = $this->configs->findAll();
            foreach ((new ClassDefinition\Listing())->load() as $class) {
                if (($configs[$class->getId()]['menu'] ?? true) === false) {
                    continue;
                }
                yield new MenuItem(
                    'class:' . $class->getName(),
                    'products',
                    $this->label($class->getTitle() ?: $class->getName()),
                    path: '/classes/' . rawurlencode($class->getName()),
                    icon: $class->getIcon() ?: 'class',
                    count: (int) ($counts[$class->getId()] ?? 0),
                    group: $this->label(trim((string) $class->getGroup()) ?: null),
                );
            }
        }

        // class layouts or the workspace settings: either right opens the page
        $settings = $user->isAllowed(Permissions::CONFIGURE) ? Permissions::CONFIGURE : Permissions::MANAGE_SETTINGS;
        yield new MenuItem('settings', 'configuration', 'nav.settings', path: '/settings', icon: 'settings', permission: $settings);
    }

    private function label(?string $text): ?string
    {
        return $this->labels ? $this->labels->label($text) : $text;
    }
}
