<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('catlyn_workspace');
        $tree->getRootNode()
            ->children()
                ->scalarNode('title')->defaultValue('Catlyn PIM')->end()
                ->integerNode('default_page_size')->defaultValue(50)->min(10)->max(500)->end()
                ->scalarNode('grid_thumbnail')->defaultValue('catlyn_workspace_grid')->end()
                ->scalarNode('upload_folder')->defaultValue('/Workspace uploads')->info('Asset folder for files uploaded from the detail page')->end()
                ->integerNode('max_upload_mb')->defaultValue(20)->min(1)->end()
                ->enumNode('asset_storage')->values(['auto', 'local', 's3', 'azure', 'other'])->defaultValue('auto')->info('Storage icon in the asset library; auto reads it from catlyn.asset.storage')->end()
                ->scalarNode('jobs_transport')->defaultValue('catlyn_core')->info('Messenger transport for bulk and export jobs; null runs them during the request')->end()
                ->scalarNode('export_dir')->defaultValue('%kernel.project_dir%/var/catlyn-workspace-exports')->end()
                ->variableNode('dashboard')
                    ->info('Dashboard for users who have not arranged their own: {widgets: [{type, class, range, size, options}]}')
                    ->defaultNull()
                ->end()
                ->integerNode('session_timeout')->defaultValue(60)->min(0)->info('Minutes of inactivity before the workspace asks to sign in again; 0 turns it off')->end()
                ->integerNode('reset_token_ttl')->defaultValue(60)->min(5)->info('Minutes a password reset link stays valid')->end()
                ->arrayNode('password_policy')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('min_length')->defaultValue(10)->min(6)->end()
                        ->booleanNode('uppercase')->defaultTrue()->end()
                        ->booleanNode('lowercase')->defaultTrue()->end()
                        ->booleanNode('digit')->defaultTrue()->end()
                        ->booleanNode('symbol')->defaultFalse()->end()
                    ->end()
                ->end()
                ->arrayNode('demo_login')
                    ->info('A public demo account shown on the login page; leave it out on real installs')
                    ->children()
                        ->scalarNode('username')->defaultNull()->end()
                        ->scalarNode('password')->defaultNull()->end()
                    ->end()
                ->end()
                ->arrayNode('sso_buttons')
                    ->info('Extra sign-in buttons on the login page, e.g. from an SSO bundle')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->end()
                            ->scalarNode('url')->isRequired()->end()
                            ->scalarNode('icon')->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('global_search')
                    ->info('Ctrl+K search; objects use each class\'s search fields')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('assets')->defaultTrue()->info('Search asset file names')->end()
                        ->booleanNode('documents')->defaultTrue()->info('Search document keys and page titles')->end()
                        ->integerNode('per_group')->defaultValue(5)->min(1)->max(20)->end()
                    ->end()
                ->end()
                ->arrayNode('frontend_extensions')
                    ->info('ES module URLs loaded before the app starts; each default-exports a function receiving the extension API')
                    ->scalarPrototype()->end()
                ->end()
            ->end();

        return $tree;
    }
}
