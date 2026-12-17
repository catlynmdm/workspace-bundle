<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Vezo\CatlynWorkspaceBundle\Apps\AppCatalog;
use Vezo\CatlynWorkspaceBundle\Apps\AppManager;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/** Collects the entries of all providers and drops what the user may not open. */
class MenuBuilder
{
    public const SECTIONS = ['overview', 'products', 'reports', 'integrations', 'apps', 'administration', 'configuration'];

    /**
     * @param iterable<MenuProviderInterface> $providers
     * @param list<array{id: string, label: string, items: list<string>}> $customSections from catlyn_workspace.menu_sections
     */
    public function __construct(
        #[AutowireIterator('catlyn_workspace.menu_provider')]
        private iterable $providers,
        #[Autowire('%catlyn_workspace.menu_sections%')]
        private array $customSections = [],
        private ?AppManager $apps = null,
        private ?UiTranslator $i18n = null,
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
        $shown = [];
        foreach ($this->providers as $provider) {
            // entries of a marketplace app go under Apps, with the app's icon, and vanish when it is off
            $app = $this->apps?->ownerOf($provider::class);
            if ($app && $this->i18n) {
                $app = AppCatalog::localize($app, $this->i18n->locale());
            }
            if ($app && !$this->apps->isEnabled($app['id'])) {
                continue;
            }
            $first = true;
            foreach ($provider->items($user) as $item) {
                if ($item->permission !== null && !$user->isAllowed($item->permission)) {
                    continue;
                }
                if ($app) {
                    $shown[$app['id']] = true;
                    // the app's main entry opens inside the workspace; further entries keep their own link
                    $item = $this->appItem($item->id, $first ? $app['name'] : $item->label, $item->path, $item->href, $app['icon'] ?? $item->icon, $first ? $app : null, $item->count);
                    $first = false;
                }
                $bySection[$moveTo[$item->id] ?? $item->section][$item->id] = $item;
            }
        }
        foreach ($this->apps?->all() ?? [] as $app) {
            $app = $this->i18n ? AppCatalog::localize($app, $this->i18n->locale()) : $app;
            // an installed app that brings no entry of its own gets one from the catalogue
            $open = $app['path'] || $app['href'];
            $allowed = $app['permission'] === null || $user->isAllowed($app['permission']);
            // a demo-only app keeps its entry: it leads to a page that says how to get it
            if (($app['enabled'] || $app['restricted']) && $open && $allowed && !isset($shown[$app['id']])) {
                $item = $this->appItem('app:' . $app['id'], $app['name'], $app['path'], $app['path'] ? null : $app['href'], $app['icon'], $app);
                $bySection[$moveTo[$item->id] ?? 'apps'][$item->id] = $item;
            }
        }
        if ($this->apps && $user->isAllowed(Permissions::MANAGE_SETTINGS)) {
            $item = new MenuItem('marketplace', 'apps', 'nav.marketplace', path: '/apps', icon: 'marketplace', order: 1000);
            $bySection[$moveTo[$item->id] ?? 'apps'][$item->id] = $item;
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

    /** An entry under Apps. An app page of this site outside the workspace opens inside the workspace layout. */
    private function appItem(string $id, string $label, ?string $path, ?string $href, ?string $icon, ?array $app, ?int $count = null): MenuItem
    {
        $local = $href !== null && str_starts_with($href, '/') && !str_starts_with($href, '//');
        if ($app && ($app['restricted'] ?? false)) {
            return new MenuItem($id, 'apps', $label, path: '/apps/open/' . $app['id'], icon: $icon, tag: 'demo');
        }
        if ($app && $path === null && $local) {
            return new MenuItem($id, 'apps', $label, path: '/apps/open/' . $app['id'], icon: $icon, count: $count);
        }

        return new MenuItem($id, 'apps', $label, $path, $href, $icon, count: $count);
    }
}
