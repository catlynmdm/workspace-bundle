<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Collects the entries of all providers and drops what the user may not open. */
class MenuBuilder
{
    public const SECTIONS = ['overview', 'products', 'reports', 'integrations', 'administration', 'configuration'];

    /** @param iterable<MenuProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator('catlyn_workspace.menu_provider')]
        private iterable $providers,
    ) {
    }

    /** @return list<array{id: string, items: list<array>}> */
    public function build(User $user): array
    {
        $bySection = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->items($user) as $item) {
                if ($item->permission !== null && !$user->isAllowed($item->permission)) {
                    continue;
                }
                $bySection[$item->section][$item->id] = $item;
            }
        }

        // known sections in their usual order, then any a bundle made up
        $order = array_flip(self::SECTIONS);
        uksort($bySection, static fn ($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99) ?: strcmp($a, $b));

        $sections = [];
        foreach ($bySection as $id => $items) {
            usort($items, static fn (MenuItem $a, MenuItem $b) => [$a->order, $a->label] <=> [$b->order, $b->label]);
            $sections[] = ['id' => (string) $id, 'items' => array_map(static fn (MenuItem $i) => $i->toArray(), $items)];
        }

        return $sections;
    }
}
