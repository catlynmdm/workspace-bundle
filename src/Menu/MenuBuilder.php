<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Collects the entries of all providers and drops what the user may not open. */
class MenuBuilder
{
    public const SECTIONS = ['overview', 'products', 'reports', 'integrations', 'administration', 'configuration'];

    /**
     * @param iterable<MenuProviderInterface> $providers
     * @param list<array{id: string, label: string, items: list<string>}> $customSections from catlyn_workspace.menu_sections
     */
    public function __construct(
        #[AutowireIterator('catlyn_workspace.menu_provider')]
        private iterable $providers,
        #[Autowire('%catlyn_workspace.menu_sections%')]
        private array $customSections = [],
    ) {
    }

    /** @return list<array{id: string, label?: string, items: list<array>}> */
    public function build(User $user): array
    {
        // entry id => configured section, so a project can regroup entries of any provider
        $moveTo = [];
        $labels = [];
        foreach ($this->customSections as $section) {
            $labels[$section['id']] = $section['label'];
            foreach ($section['items'] as $itemId) {
                $moveTo[$itemId] ??= $section['id'];
            }
        }

        $bySection = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->items($user) as $item) {
                if ($item->permission !== null && !$user->isAllowed($item->permission)) {
                    continue;
                }
                $bySection[$moveTo[$item->id] ?? $item->section][$item->id] = $item;
            }
        }

        // overview, the configured sections, the other known ones, then any a bundle made up
        $known = array_merge(['overview'], array_keys($labels), array_slice(self::SECTIONS, 1));
        $order = array_flip(array_values(array_unique($known)));
        uksort($bySection, static fn ($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99) ?: strcmp((string) $a, (string) $b));

        $sections = [];
        foreach ($bySection as $id => $items) {
            usort($items, static fn (MenuItem $a, MenuItem $b) => [$a->order, $a->label] <=> [$b->order, $b->label]);
            $section = ['id' => (string) $id];
            if (isset($labels[$id])) {
                $section['label'] = $labels[$id];
            }
            $section['items'] = array_map(static fn (MenuItem $i) => $i->toArray(), $items);
            $sections[] = $section;
        }

        return $sections;
    }
}
