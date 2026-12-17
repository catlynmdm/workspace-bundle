<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Apps;

/**
 * Builds the list of apps the marketplace shows. Three sources, later ones win per app id:
 * the bundle's own config/apps.json, installed Composer packages that describe themselves under
 * extra.catlyn.app, and the project's catlyn_workspace.apps configuration.
 */
final class AppCatalog
{
    public const ICON_SET = 'iconoir:';
    public const ICON_PATH = '/bundles/catlynworkspace/iconoir/';
    /** shipped files: `app-icon:<name>` full-colour app icons, `brand:<name>` provider logos */
    private const SHIPPED = ['app-icon:' => '/bundles/catlynworkspace/app-icons/', 'brand:' => '/bundles/catlynworkspace/brands/'];

    /**
     * @param array<string, array<string, mixed>> $configured from catlyn_workspace.apps
     *
     * @return array<string, array<string, mixed>>
     */
    public static function build(string $bundleDir, string $projectDir, array $configured): array
    {
        $apps = self::readJson($bundleDir . '/config/apps.json');

        foreach (self::installedPackages($projectDir) as $package) {
            $app = $package['extra']['catlyn']['app'] ?? null;
            if (!is_array($app)) {
                continue;
            }
            $id = (string) ($app['id'] ?? preg_replace('/-bundle$/', '', basename((string) $package['name'])));
            unset($app['id']);
            $bundles = $package['extra']['catlyn']['bundles'] ?? [];
            $apps[$id] = array_merge($apps[$id] ?? [], ['package' => $package['name'], 'bundle' => $bundles[0] ?? null], $app);
        }

        foreach ($configured as $id => $app) {
            // an unset key in the project config must not wipe what the app said about itself
            $apps[$id] = array_merge($apps[$id] ?? [], array_filter($app, static fn ($v) => $v !== null && $v !== []));
        }

        $out = [];
        foreach ($apps as $id => $app) {
            $id = (string) $id;
            if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $id) || empty($app['name']) || !empty($app['hidden'])) {
                continue;
            }
            $bundle = isset($app['bundle']) ? ltrim((string) $app['bundle'], '\\') : null;
            $icon = isset($app['icon']) ? (string) $app['icon'] : null;
            $out[$id] = [
                'id' => $id,
                'name' => (string) $app['name'],
                'vendor' => isset($app['vendor']) ? (string) $app['vendor'] : null,
                'description' => (string) ($app['description'] ?? ''),
                'package' => isset($app['package']) ? (string) $app['package'] : null,
                'bundle' => $bundle ?: null,
                'namespace' => $bundle ? substr($bundle, 0, (int) strrpos($bundle, '\\') + 1) : null,
                'icon' => self::iconUrl($icon),
                'color' => isset($app['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $app['color']) ? (string) $app['color'] : null,
                'tags' => array_values(array_map('strval', (array) ($app['tags'] ?? []))),
                // name, description and tags per interface language, e.g. {"de": {"name": …}}
                'translations' => array_filter(array_map(
                    static fn ($t) => is_array($t) ? array_intersect_key($t, ['name' => 1, 'description' => 1, 'tags' => 1]) : null,
                    (array) ($app['translations'] ?? [])
                )),
                'href' => isset($app['href']) ? (string) $app['href'] : null,
                'path' => isset($app['path']) ? (string) $app['path'] : null,
                'permission' => isset($app['permission']) ? (string) $app['permission'] : null,
                'docs' => isset($app['docs']) ? (string) $app['docs'] : null,
                // services the app connects to; a logo is optional, the name is always shown
                'worksWith' => array_values(array_filter(array_map(
                    static fn ($w) => is_array($w) && !empty($w['name'])
                        ? ['name' => (string) $w['name'], 'logo' => isset($w['logo']) ? self::iconUrl((string) $w['logo']) : null]
                        : null,
                    (array) ($app['works_with'] ?? [])
                ))),
            ];
        }
        uasort($out, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /** The app's name, description and tags in the given interface language, where it has them. */
    public static function localize(array $app, string $language): array
    {
        $t = $app['translations'][$language] ?? [];
        foreach (['name', 'description'] as $key) {
            if (isset($t[$key]) && is_string($t[$key]) && $t[$key] !== '') {
                $app[$key] = $t[$key];
            }
        }
        if (isset($t['tags']) && is_array($t['tags'])) {
            $app['tags'] = array_values(array_map('strval', $t['tags']));
        }

        return $app;
    }

    /** `iconoir:<name>`, `app-icon:<name>` and `brand:<name>` become the address of that file; anything else is taken as an address. */
    public static function iconUrl(?string $icon): ?string
    {
        foreach (self::SHIPPED as $prefix => $path) {
            if ($icon !== null && str_starts_with($icon, $prefix)) {
                return $path . preg_replace('/[^a-z0-9-]/', '', substr($icon, strlen($prefix))) . '.svg';
            }
        }

        return $icon !== null && str_starts_with($icon, self::ICON_SET)
            ? self::ICON_PATH . preg_replace('/[^a-z0-9-]/', '', substr($icon, strlen(self::ICON_SET))) . '.svg'
            : $icon;
    }

    private static function readJson(string $file): array
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }

    /** @return list<array<string, mixed>> */
    private static function installedPackages(string $projectDir): array
    {
        $data = self::readJson($projectDir . '/vendor/composer/installed.json');

        return array_values(array_filter($data['packages'] ?? $data, 'is_array'));
    }
}
