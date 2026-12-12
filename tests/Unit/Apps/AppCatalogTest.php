<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Apps;

use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\Apps\AppCatalog;

class AppCatalogTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/catlyn-apps-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/bundle/config', 0777, true);
        mkdir($this->dir . '/project/vendor/composer', 0777, true);
        file_put_contents($this->dir . '/bundle/config/apps.json', json_encode([
            'sso' => ['name' => 'Single sign-on', 'bundle' => 'Catlyn\\SsoBundle\\CatlynSsoBundle', 'icon' => 'iconoir:fingerprint', 'color' => 'red'],
        ]));
        file_put_contents($this->dir . '/project/vendor/composer/installed.json', json_encode(['packages' => [
            ['name' => 'acme/shop-sync-bundle', 'extra' => ['catlyn' => [
                'bundles' => ['Acme\\ShopSyncBundle\\AcmeShopSyncBundle'],
                'app' => ['name' => 'Shop Sync', 'icon' => '/bundles/acmeshopsync/icon.svg', 'tags' => ['Channel']],
            ]]],
            ['name' => 'acme/plain-library'],
        ]]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testBuiltInAppsGetAnIconUrlAndANamespace(): void
    {
        $apps = AppCatalog::build($this->dir . '/bundle', $this->dir . '/project', []);

        self::assertSame('/bundles/catlynworkspace/iconoir/fingerprint.svg', $apps['sso']['icon']);
        self::assertSame('Catlyn\\SsoBundle\\', $apps['sso']['namespace']);
        self::assertNull($apps['sso']['color'], 'a colour that is not #rrggbb is dropped');
    }

    public function testAPackageDescribesItself(): void
    {
        $apps = AppCatalog::build($this->dir . '/bundle', $this->dir . '/project', []);

        self::assertSame(['shop-sync', 'sso'], array_keys($apps), 'sorted by name, id from the package name');
        self::assertSame('acme/shop-sync-bundle', $apps['shop-sync']['package']);
        self::assertSame('Acme\\ShopSyncBundle\\AcmeShopSyncBundle', $apps['shop-sync']['bundle']);
        self::assertSame(['Channel'], $apps['shop-sync']['tags']);
    }

    public function testTheProjectChangesAndHidesApps(): void
    {
        $apps = AppCatalog::build($this->dir . '/bundle', $this->dir . '/project', [
            'sso' => ['name' => 'Company login', 'vendor' => null, 'tags' => [], 'hidden' => false],
            'shop-sync' => ['hidden' => true],
            'Bad Id' => ['name' => 'Ignored'],
        ]);

        self::assertSame(['sso'], array_keys($apps));
        self::assertSame('Company login', $apps['sso']['name']);
        self::assertSame('/bundles/catlynworkspace/iconoir/fingerprint.svg', $apps['sso']['icon'], 'unset keys keep the built-in value');
    }
}
