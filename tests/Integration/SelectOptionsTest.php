<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\SelectOptions\Config;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Vezo\CatlynWorkspaceBundle\ClassEditor\SelectOptionSets;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Select options are saved as config and PHP enums, which outlive a transaction,
 * so this test cleans up instead of rolling back.
 */
final class SelectOptionsTest extends IntegrationTestCase
{
    /** @var list<string> */
    private array $ids = [];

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
        foreach ($this->classes as $name) {
            ClassDefinition::getByName($name)?->delete();
        }
        foreach ($this->ids as $id) {
            Config::getById($id)?->delete();
        }
        foreach ($this->users as $user) {
            $user->delete();
        }
        parent::tearDown();
    }

    private function login(array $permissions = ['selectoptions', 'classes']): string
    {
        $user = User::create(['parentId' => 0, 'name' => 'so-' . bin2hex(random_bytes(4)), 'password' => null, 'active' => true, 'admin' => false]);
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

    public function testNeedsThePermission(): void
    {
        $this->login(['classes']);

        self::assertSame(200, $this->call('GET', '/class-editor/selectoptions'));
        self::assertSame(403, $this->call('GET', '/class-editor/selectoptions/Nothing'));
    }

    public function testOptionsAreCreatedSavedAndDeletedWhenUnused(): void
    {
        $csrf = $this->login();
        $id = 'WsColor' . bin2hex(random_bytes(3));
        $this->ids[] = $id;
        self::assertSame(422, $this->call('POST', '/class-editor/selectoptions', ['id' => 'lower'], $csrf));
        self::assertSame(201, $this->call('POST', '/class-editor/selectoptions', ['id' => $id, 'group' => 'Tests'], $csrf), $this->body());
        self::assertSame(422, $this->call('POST', '/class-editor/selectoptions', ['id' => strtolower($id)], $csrf));

        $options = [['value' => 'red', 'label' => 'Red', 'name' => 'Red'], ['value' => 'red', 'label' => 'Again']];
        self::assertSame(422, $this->call('PUT', "/class-editor/selectoptions/$id", ['options' => $options], $csrf));
        self::assertArrayHasKey('options.1.value', $this->json()['errors']);

        $options[1] = ['value' => 'blue', 'label' => ''];
        self::assertSame(200, $this->call('PUT', "/class-editor/selectoptions/$id", ['group' => 'Tests', 'options' => $options], $csrf), $this->body());
        self::assertSame(['Red', 'blue'], array_column($this->json()['selectOptions']['options'], 'label'));
        self::assertSame(['red', 'blue'], array_column(Config::getById($id)->getSelectOptionsAsData(), 'value'));

        $this->call('GET', '/class-editor/selectoptions');
        $row = array_column($this->json()['selectOptions'], null, 'id')[$id];
        self::assertSame(2, $row['options']);
        self::assertSame([], $row['usage']);

        // a select field that uses the options keeps them from being deleted
        $name = 'WsSelectHost' . bin2hex(random_bytes(3));
        $this->classes[] = $name;
        $this->call('POST', '/class-editor/classes', ['name' => $name], $csrf);
        $class = $this->json()['class']['document'];
        $class['layoutDefinitions']['children'] = [['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'Main', 'children' => [
            ['datatype' => 'data', 'fieldtype' => 'select', 'name' => 'color', 'title' => 'Color', 'optionsProviderType' => 'select_options', 'optionsProviderClass' => SelectOptionSets::PROVIDER, 'optionsProviderData' => Config::getById($id)->getEnumName(true)],
        ]]];
        $wrong = $class;
        $wrong['layoutDefinitions']['children'][0]['children'][0]['optionsProviderData'] = 'App\\Nothing';
        self::assertSame(422, $this->call('PUT', '/class-editor/classes/' . $class['id'], ['document' => $wrong], $csrf));
        self::assertSame(200, $this->call('PUT', '/class-editor/classes/' . $class['id'], ['document' => $class], $csrf), $this->body());

        $this->call('GET', "/class-editor/selectoptions/$id");
        self::assertSame([['kind' => 'class', 'class' => $name, 'field' => 'color']], $this->json()['selectOptions']['usage']);
        self::assertSame(422, $this->call('DELETE', "/class-editor/selectoptions/$id", [], $csrf));
        self::assertStringContainsString("$name.color", $this->json()['errors']['_']);

        ClassDefinition::getByName($name)->delete();
        self::assertSame(200, $this->call('DELETE', "/class-editor/selectoptions/$id", [], $csrf), $this->body());
        self::assertNull(Config::getById($id));
    }
}
