<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle;

use Catlyn\Extension\Bundle\AbstractCatlynBundle;
use Catlyn\Extension\Bundle\CatlynBundleAdminClassicInterface;
use Catlyn\Extension\Bundle\Traits\BundleAdminClassicTrait;
use Catlyn\Extension\Bundle\Traits\PackageVersionTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeInterface;

class CatlynWorkspaceBundle extends AbstractCatlynBundle implements CatlynBundleAdminClassicInterface
{
    use BundleAdminClassicTrait;
    use PackageVersionTrait;

    public const FIELD_TYPE_TAG = 'catlyn_workspace.field_type';

    public function build(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(FieldTypeInterface::class)->addTag(self::FIELD_TYPE_TAG);
    }

    public function getJsPaths(): array
    {
        return ['/bundles/catlynworkspace/admin/startup.js'];
    }

    public function getCssPaths(): array
    {
        return ['/bundles/catlynworkspace/admin/startup.css'];
    }

    public function getInstaller(): Installer
    {
        return $this->container->get(Installer::class);
    }

    public function getPath(): string
    {
        return dirname(__DIR__);
    }

    protected function getComposerPackageName(): string
    {
        return 'catlyn/workspace-bundle';
    }
}
