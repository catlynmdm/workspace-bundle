<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Field collections and object bricks are edited like classes: fields in a layout tree,
 * types limited as in the classic editor, removed fields confirmed.
 * Saves run DDL, which commits, so this test cleans up instead of rolling back.
 */
final class DefinitionEditorTest extends IntegrationTestCase
{
    /** @var list<array{string, string}> */
    private array $definitions = [];

    /** @var list<string> */
    private array $classes = [];

    /** @var list<User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->rollBack();
    }

    protected function tearDown(): void
    {
        foreach ($this->definitions as [$kind, $key]) {
            ($kind === 'objectbricks' ? Objectbrick\Definition::getByKey($key) : Fieldcollection\Definition::getByKey($key))?->delete();
        }
        foreach ($this->classes as $name) {
            if ($class = ClassDefinition::getByName($name)) {
                // the backup taken on save would otherwise meet the next class that gets this id
                $this->db->executeStatement('DELETE FROM catlyn_workspace_class_backup WHERE class_id = ?', [$class->getId()]);
                $class->delete();
            }
        }
        foreach ($this->users as $user) {
            $user->delete();
        }
        parent::tearDown();
    }

    private function login(array $permissions = ['fieldcollections', 'objectbricks', 'classes']): string
    {
        $user = User::create(['parentId' => 0, 'name' => 'defs-' . bin2hex(random_bytes(4)), 'password' => null, 'active' => true, 'admin' => false]);
        $user->setPermissions([Permissions::ACCESS, ...$permissions]);
        $user->save();
        $this->users[] = $user;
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

    private function body(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function create(string $kind, string $csrf): array
    {
        $key = ($kind === 'objectbricks' ? 'WsBrick' : 'WsColl') . bin2hex(random_bytes(3));
        $this->definitions[] = [$kind, $key];
        self::assertSame(201, $this->call('POST', "/class-editor/$kind", ['key' => $key, 'title' => 'Test', 'group' => 'Tests'], $csrf), $this->body());

        return $this->json()['definition']['document'];
    }

    private static function withFields(array $doc, array $fields): array
    {
        $doc['layoutDefinitions']['children'] = [['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'Main', 'title' => 'Main', 'children' => $fields]];

        return $doc;
    }

    private static function field(string $name, string $type = 'input'): array
    {
        return ['datatype' => 'data', 'fieldtype' => $type, 'name' => $name, 'title' => ucfirst($name)];
    }

    public function testEachKindNeedsItsPermission(): void
    {
        $this->login(['classes']);

        self::assertSame(403, $this->call('GET', '/class-editor/fieldcollections'));
        self::assertSame(403, $this->call('GET', '/class-editor/objectbricks'));
    }

    public function testTheMenuLeadsToTheFirstPartTheUserMayEdit(): void
    {
        $this->login(['objectbricks']);
        $this->call('GET', '/menu');
        $menu = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('"/class-editor/objectbricks"', $menu);
        self::assertStringNotContainsString('"/class-editor"', $menu);

        $this->login(['classes', 'objectbricks']);
        $this->call('GET', '/menu');
        self::assertStringContainsString('"/class-editor"', (string) $this->client->getResponse()->getContent());

        $this->login([]);
        $this->call('GET', '/menu');
        self::assertStringNotContainsString('/class-editor', (string) $this->client->getResponse()->getContent());
    }

    public function testFieldCollectionsAreCreatedEditedAndDeleted(): void
    {
        $csrf = $this->login();
        $doc = $this->create('fieldcollections', $csrf);
        $key = $doc['key'];
        self::assertSame(422, $this->call('POST', '/class-editor/fieldcollections', ['key' => strtolower($key)], $csrf));
        self::assertSame('This key is taken.', $this->json()['errors']['key']);

        $doc = self::withFields($doc, [self::field('label'), self::field('amount', 'numeric')]);
        self::assertSame(200, $this->call('PUT', "/class-editor/fieldcollections/$key", ['document' => $doc], $csrf), $this->body());
        self::assertSame(['label', 'amount'], array_keys(Fieldcollection\Definition::getByKey($key)->getFieldDefinitions()));

        $this->call('GET', '/class-editor/fieldcollections');
        $row = array_column($this->json()['definitions'], null, 'key')[$key];
        self::assertSame(2, $row['fields']);
        self::assertSame('Tests', $row['group']);

        // removing a field needs a confirmation
        $doc = self::withFields($doc, [self::field('label')]);
        self::assertSame(422, $this->call('PUT', "/class-editor/fieldcollections/$key", ['document' => $doc], $csrf));
        self::assertStringContainsString('amount', $this->json()['errors']['_']);
        self::assertSame(200, $this->call('PUT', "/class-editor/fieldcollections/$key", ['document' => $doc, 'confirm' => ['amount']], $csrf));
        self::assertSame(['amount'], $this->json()['removed']);

        self::assertSame(200, $this->call('GET', "/class-editor/fieldcollections/$key/export"));
        self::assertSame('Main', json_decode($this->body(), true)['layoutDefinitions']['children'][0]['name']);

        self::assertSame(422, $this->call('DELETE', "/class-editor/fieldcollections/$key", ['confirm' => 'nope'], $csrf));
        self::assertSame(200, $this->call('DELETE', "/class-editor/fieldcollections/$key", ['confirm' => $key], $csrf));
        self::assertNull(Fieldcollection\Definition::getByKey($key));
    }

    public function testAFieldCollectionCanBeBuiltFromAnExportFile(): void
    {
        $csrf = $this->login();
        $doc = self::withFields($this->create('fieldcollections', $csrf), [self::field('label')]);
        self::assertSame(200, $this->call('PUT', "/class-editor/fieldcollections/{$doc['key']}", ['document' => $doc], $csrf));
        $this->call('GET', "/class-editor/fieldcollections/{$doc['key']}/export");
        $file = json_decode($this->body(), true);

        $key = 'WsCopy' . bin2hex(random_bytes(3));
        $this->definitions[] = ['fieldcollections', $key];
        self::assertSame(201, $this->call('POST', '/class-editor/fieldcollections', ['key' => $key, 'document' => $file], $csrf), $this->body());
        self::assertSame(['label'], array_keys(Fieldcollection\Definition::getByKey($key)->getFieldDefinitions()));
        self::assertSame('Tests', $this->json()['definition']['document']['group']);

        $bad = 'WsBadColl' . bin2hex(random_bytes(3));
        $this->definitions[] = ['fieldcollections', $bad];
        $file['layoutDefinitions']['children'][0]['children'][] = self::field('localizedfields', 'localizedfields');
        $file['layoutDefinitions']['children'][0]['children'][] = self::field('1bad');
        self::assertSame(422, $this->call('POST', '/class-editor/fieldcollections', ['key' => $bad, 'document' => $file], $csrf));
        self::assertNull(Fieldcollection\Definition::getByKey($bad));
    }

    public function testTypesAreLimitedAsInTheClassicEditor(): void
    {
        $csrf = $this->login();
        $doc = $this->create('fieldcollections', $csrf);

        $doc = self::withFields($doc, [self::field('nested', 'fieldcollections'), self::field('ok')]);
        self::assertSame(422, $this->call('PUT', '/class-editor/fieldcollections/' . $doc['key'], ['document' => $doc], $csrf));
        self::assertSame(['layout.0.0.fieldtype'], array_keys($this->json()['errors']));
    }

    public function testBricksNameTheClassFieldsTheyFill(): void
    {
        $csrf = $this->login();
        $name = 'WsBrickHost' . bin2hex(random_bytes(3));
        $this->classes[] = $name;
        self::assertSame(201, $this->call('POST', '/class-editor/classes', ['name' => $name, 'title' => 'Host'], $csrf), $this->body());
        $class = $this->json()['class']['document'];
        $class['layoutDefinitions']['children'] = [['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'Main', 'children' => [self::field('specs', 'objectbricks'), self::field('note')]]];
        self::assertSame(200, $this->call('PUT', '/class-editor/classes/' . $class['id'], ['document' => $class], $csrf), $this->body());

        $doc = self::withFields($this->create('objectbricks', $csrf), [self::field('weight', 'numeric')]);
        $key = $doc['key'];

        $doc['classDefinitions'] = [['classname' => $name, 'fieldname' => 'note']];
        self::assertSame(422, $this->call('PUT', "/class-editor/objectbricks/$key", ['document' => $doc], $csrf));
        self::assertArrayHasKey('classDefinitions.0', $this->json()['errors']);

        $doc['classDefinitions'] = [['classname' => $name, 'fieldname' => 'specs']];
        self::assertSame(200, $this->call('PUT', "/class-editor/objectbricks/$key", ['document' => $doc], $csrf), $this->body());
        self::assertSame([['classname' => $name, 'fieldname' => 'specs']], $this->json()['definition']['document']['classDefinitions']);
        $classId = ClassDefinition::getByName($name)->getId();
        self::assertNotFalse($this->db->fetchOne('SHOW TABLES LIKE ?', ["object_brick_store_{$key}_{$classId}"]));

        $this->call('GET', '/class-editor/objectbricks');
        self::assertContains(['classname' => $name, 'fields' => ['specs']], $this->json()['targets']);

        // taking the class away drops the brick's tables for it
        $doc['classDefinitions'] = [];
        self::assertSame(200, $this->call('PUT', "/class-editor/objectbricks/$key", ['document' => $doc], $csrf), $this->body());
        self::assertFalse($this->db->fetchOne('SHOW TABLES LIKE ?', ["object_brick_store_{$key}_{$classId}"]));
    }
}
