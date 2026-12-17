<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\DependencyInjection;

use Vezo\CatlynWorkspaceBundle\Apps\AppCatalog;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\ConfigurableExtension;

class CatlynWorkspaceExtension extends ConfigurableExtension implements PrependExtensionInterface
{
    /** Routes job messages to the configured transport (the core queue by default). */
    public function prepend(ContainerBuilder $container): void
    {
        self::setPaths($container);

        $transport = 'catlyn_core';
        foreach ($container->getExtensionConfig('catlyn_workspace') as $config) {
            if (array_key_exists('jobs_transport', $config)) {
                $transport = $config['jobs_transport'];
            }
        }
        if ($transport) {
            $container->prependExtensionConfig('framework', [
                'messenger' => ['routing' => [\Vezo\CatlynWorkspaceBundle\Job\RunJobMessage::class => $transport]],
            ]);
        }
    }

    protected function loadInternal(array $mergedConfig, ContainerBuilder $container): void
    {
        $container->setParameter('catlyn_workspace.title', $mergedConfig['title']);
        $container->setParameter('catlyn_workspace.default_page_size', $mergedConfig['default_page_size']);
        $container->setParameter('catlyn_workspace.grid_thumbnail', $mergedConfig['grid_thumbnail']);
        $container->setParameter('catlyn_workspace.upload_folder', $mergedConfig['upload_folder']);
        $container->setParameter('catlyn_workspace.max_upload_mb', $mergedConfig['max_upload_mb']);
        $container->setParameter('catlyn_workspace.upload_job_mb', $mergedConfig['upload_job_mb']);
        $container->setParameter('catlyn_workspace.asset_storage', $mergedConfig['asset_storage']);
        $container->setParameter('catlyn_workspace.frontend_extensions', $mergedConfig['frontend_extensions']);
        $container->setParameter('catlyn_workspace.export_dir', $mergedConfig['export_dir']);
        $container->setParameter('catlyn_workspace.dashboard', $mergedConfig['dashboard']);
        $container->setParameter('catlyn_workspace.session_timeout', $mergedConfig['session_timeout']);
        $container->setParameter('catlyn_workspace.reset_token_ttl', $mergedConfig['reset_token_ttl']);
        $container->setParameter('catlyn_workspace.password_policy', $mergedConfig['password_policy']);
        $container->setParameter('catlyn_workspace.sso_buttons', $mergedConfig['sso_buttons']);
        $container->setParameter('catlyn_workspace.menu_sections', $mergedConfig['menu_sections']);
        $showcase = $mergedConfig['demo'];
        foreach ($showcase['login_buttons'] as $i => $button) {
            $showcase['login_buttons'][$i]['icon'] = AppCatalog::iconUrl($button['icon']);
        }
        $container->setParameter('catlyn_workspace.demo', $showcase);
        $container->setParameter('catlyn_workspace.object_actions', array_map(static fn (array $a) => [
            ...$a,
            'icon' => $a['icon'] !== null ? AppCatalog::iconUrl($a['icon']) : null,
        ], $mergedConfig['object_actions']));
        $container->setParameter('catlyn_workspace.dam', $mergedConfig['dam']);
        $projectDir = (string) $container->getParameter('kernel.project_dir');
        $container->setParameter('catlyn_workspace.apps', AppCatalog::build(dirname(__DIR__, 2), $projectDir, $mergedConfig['apps']));
        // a package added or removed with Composer changes the list
        $container->addResource(new FileResource(dirname(__DIR__, 2) . '/config/apps.json'));
        $container->addResource(new FileExistenceResource($projectDir . '/vendor/composer/installed.json'));
        if (is_file($projectDir . '/vendor/composer/installed.json')) {
            $container->addResource(new FileResource($projectDir . '/vendor/composer/installed.json'));
        }
        $demo = $mergedConfig['demo_login'] ?? [];
        $container->setParameter('catlyn_workspace.demo_login', !empty($demo['username'])
            ? ['username' => (string) $demo['username'], 'password' => (string) ($demo['password'] ?? '')]
            : null);
        $container->setParameter('catlyn_workspace.global_search', $mergedConfig['global_search']);
        $container->setParameter('catlyn_workspace.theme', $mergedConfig['theme']);

        $container->registerForAutoconfiguration(\Vezo\CatlynWorkspaceBundle\Menu\MenuProviderInterface::class)
            ->addTag('catlyn_workspace.menu_provider');

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');
    }

    /**
     * Turns the base path into the route prefix, cookie path and firewall pattern.
     * Done in prepend so the security config sees them.
     */
    public static function setPaths(ContainerBuilder $container): void
    {
        $base = $container->hasParameter('catlyn_workspace.base_path')
            ? (string) $container->getParameter('catlyn_workspace.base_path')
            : '/';
        $prefix = rtrim('/' . trim($base, '/'), '/');

        // the admin firewall has no context of its own, so Symfony uses its name
        if (!$container->hasParameter('catlyn_workspace.firewall_context')) {
            $container->setParameter('catlyn_workspace.firewall_context', 'catlyn_admin');
        }
        $container->setParameter('catlyn_workspace.route_prefix', $prefix);
        $container->setParameter('catlyn_workspace.cookie_path', $prefix ?: '/');
        // at the root the workspace takes everything the admin and static files don't
        $container->setParameter('catlyn_workspace.firewall_pattern', $prefix === ''
            ? '^/(?!admin(/|$)|bundles/|asset/webdav|_(wdt|profiler|fragment)/)'
            : '^' . preg_quote($prefix) . '(/.*)?$');
    }
}
