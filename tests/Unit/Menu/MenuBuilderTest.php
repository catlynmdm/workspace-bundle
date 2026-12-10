<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Menu;

use Catlyn\Model\User;
use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\Menu\MenuBuilder;
use Vezo\CatlynWorkspaceBundle\Menu\MenuItem;
use Vezo\CatlynWorkspaceBundle\Menu\MenuProviderInterface;

final class MenuBuilderTest extends TestCase
{
    private function provider(): MenuProviderInterface
    {
        return new class implements MenuProviderInterface {
            public function items(User $user): iterable
            {
                yield new MenuItem('dashboard', 'overview', 'nav.dashboard', path: '/');
                yield new MenuItem('class:Product', 'products', 'Product', path: '/classes/Product');
                yield new MenuItem('class:Order', 'products', 'Orders', path: '/classes/Order');
                yield new MenuItem('assets', 'products', 'nav.assets', path: '/assets');
                yield new MenuItem('settings', 'configuration', 'nav.settings', path: '/settings');
            }
        };
    }

    private function user(): User
    {
        // admins may open every entry
        $user = new User();
        $user->setAdmin(true);

        return $user;
    }

    public function testWithoutConfigTheProvidersSectionsAreKept(): void
    {
        $sections = (new MenuBuilder([$this->provider()]))->build($this->user());

        self::assertSame(['overview', 'products', 'configuration'], array_column($sections, 'id'));
        self::assertArrayNotHasKey('label', $sections[1]);
    }

    public function testConfiguredSectionsTakeTheirEntriesInOrderAfterOverview(): void
    {
        $sections = (new MenuBuilder([$this->provider()], [
            ['id' => 'pim', 'label' => 'PIM', 'items' => ['class:Product']],
            ['id' => 'dam', 'label' => 'DAM', 'items' => ['assets']],
            ['id' => 'ecommerce', 'label' => 'E-commerce', 'items' => ['class:Order', 'class:Missing']],
        ]))->build($this->user());

        self::assertSame(['overview', 'pim', 'dam', 'ecommerce', 'configuration'], array_column($sections, 'id'));
        self::assertSame('E-commerce', $sections[3]['label']);
        self::assertSame(['class:Order'], array_column($sections[3]['items'], 'id'));
        self::assertSame(['assets'], array_column($sections[2]['items'], 'id'));
    }

    public function testEntriesNotListedStayWhereTheProviderPutThem(): void
    {
        $sections = (new MenuBuilder([$this->provider()], [
            ['id' => 'pim', 'label' => 'PIM', 'items' => ['class:Product']],
        ]))->build($this->user());

        $products = array_values(array_filter($sections, static fn ($s) => $s['id'] === 'products'))[0];
        self::assertSame(['class:Order', 'assets'], array_column($products['items'], 'id'));
    }
}
