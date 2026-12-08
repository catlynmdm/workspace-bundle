<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigRepository;
use Vezo\CatlynWorkspaceBundle\Menu\MenuBuilder;
use Vezo\CatlynWorkspaceBundle\Search\GlobalSearch;

final class GlobalSearchTest extends IntegrationTestCase
{
    private function admin(): User
    {
        return User::getByName('admin') ?: throw new \RuntimeException('admin user missing');
    }

    private function found(string $q, ?User $user = null): array
    {
        $out = [];
        foreach ($this->service(GlobalSearch::class)->search($user ?? $this->admin(), $q)['groups'] as $group) {
            $out[$group['class'] ?? $group['kind']] = $group;
        }

        return $out;
    }

    public function testFindsObjectsOfEveryClassByTheirSearchFields(): void
    {
        $sku = (string) $this->db->fetchOne('SELECT sku FROM object_PROD ORDER BY id LIMIT 1');
        $groups = $this->found($sku);
        self::assertSame(1, $groups['Product']['total']);
        self::assertSame($sku, $groups['Product']['items'][0]['sub']);
        self::assertArrayNotHasKey('Device', $groups);

        $code = (string) $this->db->fetchOne('SELECT code FROM object_DEV ORDER BY id LIMIT 1');
        self::assertSame($code, $this->found($code)['Device']['items'][0]['sub']);
    }

    public function testFindsAssetsByFileName(): void
    {
        $name = (string) $this->db->fetchOne("SELECT filename FROM assets WHERE type = 'image' ORDER BY id LIMIT 1");
        $titles = array_column($this->found(pathinfo($name, PATHINFO_FILENAME))['assets']['items'] ?? [], 'title');
        self::assertContains($name, $titles);
    }

    public function testShortQueriesFindNothing(): void
    {
        self::assertSame([], $this->found('c'));
    }

    public function testClassesCanOptOutOfGlobalSearchAndTheMenu(): void
    {
        $product = ClassDefinition::getByName('Product');
        $repo = $this->service(ClassConfigRepository::class);
        $repo->save($product->getId(), ['search' => ['fields' => ['sku'], 'global' => false], 'menu' => false] + ($repo->find($product->getId()) ?? []));

        $sku = (string) $this->db->fetchOne('SELECT sku FROM object_PROD ORDER BY id LIMIT 1');
        self::assertArrayNotHasKey('Product', $this->found($sku));

        $ids = [];
        foreach ($this->service(MenuBuilder::class)->build($this->admin()) as $section) {
            array_push($ids, ...array_column($section['items'], 'id'));
        }
        self::assertContains('class:Device', $ids);
        self::assertNotContains('class:Product', $ids);
    }

    public function testRespectsPermissions(): void
    {
        $user = new User();
        $user->setName('search-' . uniqid());
        $user->setActive(true);
        $user->setPermissions(['catlyn_workspace_access']);
        $user->save();

        $sku = (string) $this->db->fetchOne('SELECT sku FROM object_PROD ORDER BY id LIMIT 1');
        self::assertSame([], $this->found($sku, $user));
    }
}
