<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Real requests through the firewall and controllers, as users with limited rights.
 */
final class PermissionTest extends IntegrationTestCase
{
    private function user(array $permissions, array $workspaces = [], bool $admin = false): User
    {
        $user = User::create([
            'parentId' => 0,
            'name' => 'workspace-test-' . bin2hex(random_bytes(4)),
            'password' => null,
            'active' => true,
            'admin' => $admin,
        ]);
        $user->setPermissions($permissions);
        $list = [];
        foreach ($workspaces as $path => $rights) {
            $ws = new User\Workspace\DataObject();
            $ws->setValues(['cpath' => $path, 'cid' => (int) $this->db->fetchOne("SELECT id FROM objects WHERE CONCAT(path, `key`) = ? OR (? = '/' AND id = 1)", [$path, $path])] + $rights);
            $ws->setUserId($user->getId());
            $list[] = $ws;
        }
        $user->setWorkspacesObject($list);
        $user->save();

        return $user;
    }

    private function login(User $user): string
    {
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);

        return $m[1] ?? '';
    }

    private function call(string $method, string $path, ?array $body = null, ?string $csrf = null): int
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($csrf !== null) {
            $server['HTTP_X_CATLYN_CSRF_TOKEN'] = $csrf;
        }
        $this->client->request($method, $this->url('/api/v1' . $path), [], [], $server, $body === null ? null : json_encode($body));

        return $this->client->getResponse()->getStatusCode();
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function firstId(string $class): int
    {
        return (int) $this->db->fetchOne('SELECT id FROM objects WHERE className = ? ORDER BY id LIMIT 1', [$class]);
    }

    public function testAnonymousGets401(): void
    {
        self::assertSame(401, $this->call('GET', '/classes'));
    }

    public function testWorkspacePermissionIsRequired(): void
    {
        $this->login($this->user(['objects'], ['/' => ['list' => true, 'view' => true]]));

        self::assertSame(403, $this->call('GET', '/classes'));
    }

    public function testPathWorkspacesLimitObjectsAndListings(): void
    {
        $this->login($this->user([Permissions::ACCESS, 'objects'], ['/Products' => ['list' => true, 'view' => true]]));

        self::assertSame(200, $this->call('GET', '/objects/' . $this->firstId('Product')));
        self::assertSame(403, $this->call('GET', '/objects/' . $this->firstId('Device')));

        self::assertSame(200, $this->call('GET', '/classes/Product/objects?pageSize=1'));
        self::assertSame($this->countSql("SELECT COUNT(*) FROM objects WHERE className = 'Product'"), $this->json()['total']);
        self::assertSame(200, $this->call('GET', '/classes/Device/objects?pageSize=1'));
        self::assertSame(0, $this->json()['total'], 'devices sit outside the user\'s workspace');
    }

    public function testMenuCountsFollowWorkspaces(): void
    {
        $this->login($this->user([Permissions::ACCESS, 'objects'], ['/Devices' => ['list' => true, 'view' => true]]));

        self::assertSame(200, $this->call('GET', '/menu'));
        $counts = [];
        foreach ($this->json()['sections'] as $section) {
            foreach ($section['items'] as $item) {
                $counts[$item['id']] = $item['count'] ?? null;
            }
        }
        self::assertSame(0, $counts['class:Product']);
        self::assertSame($this->countSql("SELECT COUNT(*) FROM objects WHERE className = 'Device'"), $counts['class:Device']);
    }

    public function testDeeperWorkspaceEntryWins(): void
    {
        $hidden = (string) $this->db->fetchOne("SELECT CONCAT(path, `key`) FROM objects WHERE className = 'Device' ORDER BY id LIMIT 1");
        $this->login($this->user([Permissions::ACCESS, 'objects'], [
            '/Devices' => ['list' => true, 'view' => true],
            $hidden => ['list' => false, 'view' => false],
        ]));

        $this->call('GET', '/classes/Device/objects?pageSize=1');
        self::assertSame($this->countSql("SELECT COUNT(*) FROM objects WHERE className = 'Device'") - 1, $this->json()['total']);
    }

    public function testTheUsersOwnEntryWinsOverItsRolesOnTheSamePath(): void
    {
        $role = User\Role::create(['parentId' => 0, 'name' => 'workspace-role-' . bin2hex(random_bytes(4))]);
        $rows = [];
        foreach (['/Products' => true, '/Devices' => true] as $path => $view) {
            $ws = new User\Workspace\DataObject();
            $ws->setValues(['cpath' => $path, 'cid' => (int) $this->db->fetchOne('SELECT id FROM objects WHERE CONCAT(path, `key`) = ?', [$path]), 'list' => $view, 'view' => $view]);
            $ws->setUserId($role->getId());
            $rows[] = $ws;
        }
        $role->setWorkspacesObject($rows);
        $role->save();
        $user = $this->user([Permissions::ACCESS, 'objects'], ['/Devices' => ['list' => false, 'view' => false]]);
        $user->setRoles([$role->getId()]);
        $user->save();
        $this->login($user);

        $this->call('GET', '/classes/Product/objects?pageSize=1');
        self::assertSame($this->countSql("SELECT COUNT(*) FROM objects WHERE className = 'Product'"), $this->json()['total'], 'the role opens products');
        $this->call('GET', '/classes/Device/objects?pageSize=1');
        self::assertSame(0, $this->json()['total'], 'the user\'s own entry closes devices again');
    }

    public function testNoWorkspaceEntryMeansNoObjects(): void
    {
        $this->login($this->user([Permissions::ACCESS, 'objects'], []));

        $this->call('GET', '/classes/Product/objects?pageSize=1');
        self::assertSame(0, $this->json()['total']);
    }

    public function testWritesNeedCsrfToken(): void
    {
        $csrf = $this->login($this->user([Permissions::ACCESS, 'objects'], ['/' => ['list' => true, 'view' => true, 'save' => true]]));
        $id = $this->firstId('Product');

        self::assertSame(403, $this->call('PUT', "/objects/$id", ['values' => ['brand' => 'X']]));
        self::assertSame(403, $this->call('PUT', "/objects/$id", ['values' => ['brand' => 'X']], 'wrong-token'));
        // with the token the request gets through to validation (an unknown field, so nothing is saved)
        self::assertNotSame('', $csrf);
        self::assertSame(422, $this->call('PUT', "/objects/$id", ['values' => ['nope' => 'X']], $csrf));
    }

    public function testSaveNeedsSavePermission(): void
    {
        $csrf = $this->login($this->user([Permissions::ACCESS, 'objects'], ['/' => ['list' => true, 'view' => true, 'save' => false]]));
        $id = $this->firstId('Product');

        self::assertSame(200, $this->call('GET', "/objects/$id"));
        self::assertSame(403, $this->call('PUT', "/objects/$id", ['values' => ['brand' => 'X']], $csrf));
    }

    public function testLanguagePermissionsLimitLocalizedFields(): void
    {
        $csrf = $this->login($this->user([Permissions::ACCESS, 'objects'], [
            '/' => ['list' => true, 'view' => true, 'save' => true, 'lEdit' => 'en', 'lView' => 'en,de'],
        ]));
        $id = $this->firstId('Product');

        $this->call('GET', "/objects/$id?locale=de");
        $fields = $this->json()['fields'] ?? [];
        self::assertSame('language', $fields['name']['access']['reason'] ?? null, 'German names are read-only for this user');

        self::assertSame(422, $this->call('PUT', "/objects/$id", ['locale' => 'de', 'values' => ['name' => 'Neu']], $csrf));
        self::assertArrayHasKey('name', $this->json()['errors'] ?? []);

        $this->call('GET', "/objects/$id?locale=fr");
        self::assertFalse($this->json()['fields']['name']['access']['view'] ?? true, 'French is not viewable');
    }

    public function testConfigureAndBulkPermissions(): void
    {
        $csrf = $this->login($this->user([Permissions::ACCESS, 'objects'], ['/' => ['list' => true, 'view' => true, 'save' => true]]));

        self::assertSame(403, $this->call('PUT', '/classes/Product/config', ['grid' => []], $csrf));
        self::assertStringContainsString(Permissions::CONFIGURE, $this->json()['message'] ?? '');
        self::assertSame(403, $this->call('POST', '/classes/Product/jobs', ['type' => 'bulk_edit', 'selection' => ['ids' => [$this->firstId('Product')]], 'options' => []], $csrf));
    }

    public function testAdminSeesEverything(): void
    {
        $this->login($this->user([], [], true));

        $this->call('GET', '/classes/Device/objects?pageSize=1');
        self::assertSame($this->countSql("SELECT COUNT(*) FROM objects WHERE className = 'Device'"), $this->json()['total']);
    }
}
