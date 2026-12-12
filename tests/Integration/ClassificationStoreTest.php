<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Classificationstore\KeyConfig;
use Catlyn\Model\DataObject\Classificationstore\StoreConfig;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/** Stores, keys, groups and collections of the classification store, edited like in the classic admin. */
final class ClassificationStoreTest extends IntegrationTestCase
{
    private function login(array $permissions = ['classificationstore']): string
    {
        $user = User::create(['parentId' => 0, 'name' => 'cs-' . bin2hex(random_bytes(4)), 'password' => null, 'active' => true, 'admin' => false]);
        $user->setPermissions([Permissions::ACCESS, ...$permissions]);
        $user->save();
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);

        return $m[1] ?? '';
    }

    private function call(string $method, string $path, ?array $body = null, ?string $csrf = null, array $query = []): int
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($csrf !== null) {
            $server['HTTP_X_CATLYN_CSRF_TOKEN'] = $csrf;
        }
        $this->client->request($method, $this->url('/api/v1' . $path) . ($query ? '?' . http_build_query($query) : ''), [], [], $server, $body === null ? null : json_encode($body));

        return $this->client->getResponse()->getStatusCode();
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function body(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function store(string $csrf): int
    {
        self::assertSame(201, $this->call('POST', '/class-editor/stores', ['name' => 'Specs ' . bin2hex(random_bytes(3))], $csrf), $this->body());

        return $this->json()['store']['id'];
    }

    public function testNeedsThePermission(): void
    {
        $this->login(['classes']);

        self::assertSame(403, $this->call('GET', '/class-editor/stores'));
    }

    public function testKeysAreCreatedEditedAndDisabled(): void
    {
        $csrf = $this->login();
        $store = $this->store($csrf);

        self::assertSame(422, $this->call('POST', "/class-editor/stores/$store/keys", ['name' => 'weight', 'type' => 'image'], $csrf));
        self::assertArrayHasKey('type', $this->json()['errors']);
        self::assertSame(201, $this->call('POST', "/class-editor/stores/$store/keys", ['name' => 'weight', 'type' => 'numeric'], $csrf), $this->body());
        $key = $this->json()['key'];
        self::assertSame('numeric', $key['definition']['fieldtype']);
        self::assertSame(422, $this->call('POST', "/class-editor/stores/$store/keys", ['name' => 'weight', 'type' => 'input'], $csrf));

        $definition = ['fieldtype' => 'quantityValue', 'title' => 'Weight', 'name' => 'ignored'];
        self::assertSame(200, $this->call('PUT', "/class-editor/stores/$store/keys/{$key['id']}", ['description' => 'Net weight', 'definition' => $definition], $csrf), $this->body());
        $config = KeyConfig::getById($key['id'], true);
        self::assertSame('quantityValue', $config->getType());
        self::assertSame('Weight', $config->getTitle());
        self::assertSame('weight', json_decode($config->getDefinition(), true)['name']);

        self::assertSame(422, $this->call('PUT', "/class-editor/stores/$store/keys/{$key['id']}", ['definition' => ['fieldtype' => 'fieldcollections']], $csrf));
        self::assertArrayHasKey('definition.fieldtype', $this->json()['errors']);

        self::assertSame(200, $this->call('PUT', "/class-editor/stores/$store/keys/{$key['id']}", ['enabled' => false, 'definition' => $definition], $csrf));
        $this->call('GET', "/class-editor/stores/$store/keys");
        self::assertSame(0, $this->json()['total']);
        $this->call('GET', "/class-editor/stores/$store/keys", query: ['disabled' => 1, 'q' => 'WEI']);
        self::assertSame(['weight'], array_column($this->json()['keys'], 'name'));
    }

    public function testDeletingAKeyRemovesItsValuesOnceConfirmed(): void
    {
        $csrf = $this->login();
        $store = $this->store($csrf);
        $this->call('POST', "/class-editor/stores/$store/keys", ['name' => 'colour', 'type' => 'input'], $csrf);
        $key = $this->json()['key']['id'];
        $this->call('POST', "/class-editor/stores/$store/groups", ['name' => 'Look'], $csrf);
        $group = $this->json()['group']['id'];
        $this->call('PUT', "/class-editor/stores/$store/groups/$group", ['name' => 'Look', 'keys' => [['id' => $key]]], $csrf);

        $table = $this->db->fetchOne("SHOW TABLES LIKE 'object\\_classificationstore\\_data\\_%'");
        if ($table) {
            // a stored value without an object behind it; the test transaction rolls it back
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            $this->db->insert($table, ['id' => 999999, 'groupId' => $group, 'keyId' => $key, 'value' => 'red', 'fieldname' => 'x', 'language' => 'default']);
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
        $this->call('GET', "/class-editor/stores/$store/keys/$key");
        self::assertSame($table ? 1 : 0, $this->json()['key']['values']);

        self::assertSame(422, $this->call('DELETE', "/class-editor/stores/$store/keys/$key", ['confirm' => 'nope'], $csrf));
        self::assertArrayHasKey('confirm', $this->json()['errors']);
        self::assertSame(200, $this->call('DELETE', "/class-editor/stores/$store/keys/$key", ['confirm' => 'colour'], $csrf), $this->body());
        self::assertSame($table ? 1 : 0, $this->json()['values']);
        self::assertNull(KeyConfig::getById($key, true));
        $this->call('GET', "/class-editor/stores/$store/groups/$group");
        self::assertSame([], $this->json()['group']['keys']);
    }

    public function testAStoreIsDeletedWithItsContentsUnlessAFieldUsesIt(): void
    {
        $csrf = $this->login();
        $store = $this->store($csrf);
        $name = StoreConfig::getById($store)->getName();
        $this->call('POST', "/class-editor/stores/$store/keys", ['name' => 'depth', 'type' => 'numeric'], $csrf);
        $this->call('POST', "/class-editor/stores/$store/groups", ['name' => 'Size'], $csrf);
        $this->call('POST', "/class-editor/stores/$store/collections", ['name' => 'All'], $csrf);

        self::assertSame(422, $this->call('DELETE', "/class-editor/stores/$store", ['confirm' => 'nope'], $csrf));
        self::assertSame(200, $this->call('DELETE', "/class-editor/stores/$store", ['confirm' => $name], $csrf), $this->body());
        self::assertNull(StoreConfig::getById($store));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM classificationstore_keys WHERE storeId = ?', [$store]));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM classificationstore_collections WHERE storeId = ?', [$store]));

        // a store a class field holds stays
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            foreach ($class->getFieldDefinitions() as $field) {
                if ($field instanceof ClassDefinition\Data\Classificationstore && ($used = StoreConfig::getById($field->getStoreId()))) {
                    self::assertSame(422, $this->call('DELETE', "/class-editor/stores/{$used->getId()}", ['confirm' => $used->getName()], $csrf));
                    self::assertStringContainsString($class->getName() . '.' . $field->getName(), $this->json()['errors']['_']);

                    return;
                }
            }
        }
    }

    public function testGroupsHoldKeysInOrderAndCollectionsHoldGroups(): void
    {
        $csrf = $this->login();
        $store = $this->store($csrf);
        $other = $this->store($csrf);
        $ids = [];
        foreach (['height', 'width'] as $name) {
            $this->call('POST', "/class-editor/stores/$store/keys", ['name' => $name, 'type' => 'numeric'], $csrf);
            $ids[$name] = $this->json()['key']['id'];
        }
        $this->call('POST', "/class-editor/stores/$other/keys", ['name' => 'alien', 'type' => 'input'], $csrf);
        $alien = $this->json()['key']['id'];

        self::assertSame(201, $this->call('POST', "/class-editor/stores/$store/groups", ['name' => 'Dimensions'], $csrf), $this->body());
        $group = $this->json()['group']['id'];
        self::assertSame(422, $this->call('POST', "/class-editor/stores/$store/groups", ['name' => 'Dimensions'], $csrf));

        $keys = [['id' => $ids['width'], 'mandatory' => true], ['id' => $ids['height']]];
        self::assertSame(200, $this->call('PUT', "/class-editor/stores/$store/groups/$group", ['name' => 'Dimensions', 'keys' => $keys], $csrf), $this->body());
        self::assertSame(['width', 'height'], array_column($this->json()['group']['keys'], 'name'));
        self::assertSame([true, false], array_column($this->json()['group']['keys'], 'mandatory'));
        self::assertSame(422, $this->call('PUT', "/class-editor/stores/$store/groups/$group", ['name' => 'Dimensions', 'keys' => [['id' => $alien]]], $csrf));

        $this->call('GET', "/class-editor/stores/$store/keys/{$ids['width']}");
        self::assertSame([['id' => $group, 'name' => 'Dimensions']], $this->json()['key']['groups']);

        self::assertSame(201, $this->call('POST', "/class-editor/stores/$store/collections", ['name' => 'Furniture'], $csrf));
        $collection = $this->json()['collection']['id'];
        self::assertSame(200, $this->call('PUT', "/class-editor/stores/$store/collections/$collection", ['name' => 'Furniture', 'groups' => [$group]], $csrf), $this->body());
        self::assertSame(['Dimensions'], array_column($this->json()['collection']['groups'], 'name'));

        $this->call('GET', '/class-editor/stores');
        $row = array_column($this->json()['stores'], null, 'id')[$store];
        self::assertSame([2, 1, 1], [$row['keys'], $row['groups'], $row['collections']]);

        // a group from another store is not found there
        self::assertSame(404, $this->call('GET', "/class-editor/stores/$other/groups/$group"));
        self::assertSame(200, $this->call('DELETE', "/class-editor/stores/$store/groups/$group", [], $csrf));
        $this->call('GET', "/class-editor/stores/$store/collections/$collection");
        self::assertSame([], $this->json()['collection']['groups']);
        self::assertSame(200, $this->call('DELETE', "/class-editor/stores/$store/collections/$collection", [], $csrf));
    }
}
