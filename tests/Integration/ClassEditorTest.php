<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\Icons\CatlynIcons;

/**
 * The class editor saves like the classic admin: PHP class and table columns follow,
 * removing fields needs a confirmation, and every save leaves a backup.
 * Class saves run DDL, which commits, so this test cleans up instead of rolling back.
 */
final class ClassEditorTest extends IntegrationTestCase
{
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
            $class = ClassDefinition::getByName($name);
            if ($class) {
                $this->db->executeStatement('DELETE FROM catlyn_workspace_class_backup WHERE class_id = ?', [$class->getId()]);
                $class->delete();
            }
            // a class deleted through the API leaves its backups behind, which the next class with its id would see
            $this->db->executeStatement('DELETE FROM catlyn_workspace_class_backup WHERE class_name = ?', [$name]);
        }
        foreach ($this->users as $user) {
            $user->delete();
        }
        parent::tearDown();
    }

    private function login(array $permissions = ['classes'], bool $admin = false): string
    {
        $user = User::create(['parentId' => 0, 'name' => 'class-editor-' . bin2hex(random_bytes(4)), 'password' => null, 'active' => true, 'admin' => $admin]);
        $user->setPermissions([Permissions::ACCESS, 'objects', ...$permissions]);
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

    /** Creates a class through the API and returns its document. */
    private function create(string $csrf): array
    {
        $name = 'WsEditor' . bin2hex(random_bytes(3));
        $this->classes[] = $name;
        self::assertSame(201, $this->call('POST', '/class-editor/classes', ['name' => $name, 'title' => 'Editor test'], $csrf), $this->body());

        return $this->json()['class']['document'];
    }

    private static function field(string $name, string $type = 'input', array $extra = []): array
    {
        return ['datatype' => 'data', 'fieldtype' => $type, 'name' => $name, 'title' => ucfirst($name)] + $extra;
    }

    private static function withFields(array $doc, array $fields): array
    {
        $doc['layoutDefinitions']['children'] = [
            ['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'General', 'title' => 'General', 'children' => $fields],
        ];

        return $doc;
    }

    private function columns(string $classId): array
    {
        return $this->db->fetchFirstColumn(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['object_store_' . $classId]
        );
    }

    public function testNeedsTheClassesPermission(): void
    {
        $this->login([]);

        self::assertSame(403, $this->call('GET', '/class-editor/classes'), $this->body());
        self::assertSame(403, $this->call('GET', '/class-editor/types'), $this->body());
    }

    public function testTypesComeFromCatlynsTypeMap(): void
    {
        $this->login();
        self::assertSame(200, $this->call('GET', '/class-editor/types'));
        $types = array_column($this->json()['types'], null, 'type');

        self::assertSame('data', $types['input']['kind']);
        self::assertSame(190, $types['input']['defaults']['columnLength']);
        self::assertSame('relation', $types['manyToManyObjectRelation']['group']);
        self::assertTrue($types['panel']['container']);
        self::assertTrue($types['localizedfields']['container']);
        self::assertSame('/bundles/catlynworkspace/icons/language.svg', $types['localizedfields']['icon']);
        self::assertSame('/bundles/catlynworkspace/icons/panel.svg', $types['panel']['icon']);
        self::assertSame('/bundles/catlynworkspace/icons/field.svg', CatlynIcons::forType('somethingNew'));
    }

    public function testIconsComeFromCatlynsIconSet(): void
    {
        $this->login();
        self::assertSame(200, $this->call('GET', '/class-editor/icons'));
        $sets = array_column($this->json()['sets'], 'icons', 'set');

        self::assertSame(['objects', 'sections', 'fields', 'layout'], array_keys($sets));
        self::assertContains('/bundles/catlynworkspace/icons/product.svg', $sets['objects']);
        self::assertSame('/bundles/catlynworkspace/icons/category.svg', CatlynIcons::forClassic('/bundles/catlynadmin/img/flat-color-icons/genealogy.svg'));
        self::assertSame('/bundles/catlynworkspace/icons/field.svg', CatlynIcons::forClassic('/bundles/pimcoreadmin/img/flat-color-icons/unknown_thing.svg'));
        self::assertNull(CatlynIcons::forClassic('/var/assets/our-own.svg'));
    }

    public function testAddingAFieldWritesThePhpClassAndTheColumn(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        $draft = self::withFields($doc, [self::field('sku'), self::field('weight', 'numeric', ['decimalPrecision' => 2])]);

        self::assertSame(200, $this->call('POST', "/class-editor/classes/{$doc['id']}/plan", ['document' => $draft], $csrf), $this->body());
        self::assertSame(['sku', 'weight'], array_column($this->json()['diff']['added'], 'name'));
        self::assertSame([], $this->json()['diff']['dataLoss']);

        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $draft], $csrf), $this->body());
        $class = ClassDefinition::getById($doc['id']);
        self::assertInstanceOf(ClassDefinition\Data\Input::class, $class->getFieldDefinition('sku'));
        self::assertTrue(method_exists('Catlyn\\Model\\DataObject\\' . $class->getName(), 'getSku'));
        self::assertContains('sku', $this->columns($doc['id']));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM catlyn_workspace_class_backup WHERE class_id = ?', [$doc['id']]));
    }

    public function testRemovingOrRenamingAFieldNeedsConfirmation(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, [self::field('sku'), self::field('ean')])], $csrf), $this->body());
        $saved = $this->json()['class']['document'];

        // sku renamed to articleNumber, ean removed
        $draft = self::withFields($saved, [self::field('articleNumber')]);
        self::assertSame(200, $this->call('POST', "/class-editor/classes/{$doc['id']}/plan", ['document' => $draft, 'renames' => ['articleNumber' => 'sku']], $csrf));
        $diff = $this->json()['diff'];
        self::assertSame([['from' => 'sku', 'to' => 'articleNumber', 'type' => 'input']], $diff['renamed']);
        self::assertSame(['ean'], array_column($diff['removed'], 'name'));
        self::assertSame(['ean', 'sku'], $diff['dataLoss']);

        self::assertSame(422, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $draft, 'confirm' => ['ean']], $csrf));
        self::assertStringContainsString('sku', $this->json()['errors']['_']);
        self::assertContains('sku', $this->columns($doc['id']));

        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $draft, 'confirm' => ['ean', 'sku']], $csrf), $this->body());
        $columns = $this->columns($doc['id']);
        self::assertContains('articleNumber', $columns);
        self::assertNotContains('ean', $columns);
    }

    public function testInvalidNamesAreFieldErrors(): void
    {
        $csrf = $this->login();
        self::assertSame(422, $this->call('POST', '/class-editor/classes', ['name' => 'list'], $csrf));
        self::assertArrayHasKey('name', $this->json()['errors']);
        self::assertSame(422, $this->call('POST', '/class-editor/classes', ['name' => '9lives'], $csrf));

        $doc = $this->create($csrf);
        $draft = self::withFields($doc, [self::field('sku'), self::field('SKU'), self::field('children'), self::field('bad name'), ['datatype' => 'data', 'fieldtype' => 'noSuchType', 'name' => 'x']]);
        self::assertSame(422, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $draft], $csrf));
        $errors = $this->json()['errors'];
        self::assertArrayHasKey('layout.0.1.name', $errors, 'duplicate, ignoring case');
        self::assertArrayHasKey('layout.0.2.name', $errors, 'reserved by Catlyn');
        self::assertArrayHasKey('layout.0.3.name', $errors, 'not an identifier');
        self::assertArrayHasKey('layout.0.4.fieldtype', $errors);
    }

    public function testAStaleCopyIsRefused(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, [self::field('sku')])], $csrf));

        $doc['modificationDate'] -= 10;
        self::assertSame(422, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, [self::field('ean')])], $csrf));
        self::assertStringContainsString('meanwhile', $this->json()['errors']['_']);
    }

    /** The demo classes, with bricks, collections and localized fields, survive an export and re-import unchanged. */
    public function testExportedClassesPlanToNoChange(): void
    {
        $csrf = $this->login();
        foreach (['Product', 'Device'] as $name) {
            $class = ClassDefinition::getByName($name);
            self::assertSame(200, $this->call('GET', "/class-editor/classes/{$class->getId()}/export"));
            $exported = json_decode($this->body(), true);
            self::assertArrayNotHasKey('name', $exported, 'classic export format');

            self::assertSame(200, $this->call('POST', "/class-editor/classes/{$class->getId()}/plan", ['document' => $exported], $csrf), $this->body());
            self::assertTrue($this->json()['diff']['empty'], $name . ': ' . json_encode($this->json()['diff']));

            self::assertSame(200, $this->call('GET', "/class-editor/classes/{$class->getId()}"));
            $doc = $this->json()['class']['document'];
            self::assertSame(200, $this->call('POST', "/class-editor/classes/{$class->getId()}/plan", ['document' => $doc], $csrf));
            self::assertTrue($this->json()['diff']['empty'], $name);
        }
    }

    public function testBackupsHoldThePreviousDefinition(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, [self::field('sku')])], $csrf));
        $saved = $this->json()['class']['document'];
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($saved, [self::field('sku'), self::field('ean')])], $csrf));

        self::assertSame(200, $this->call('GET', "/class-editor/classes/{$doc['id']}/backups"));
        $backups = $this->json()['backups'];
        self::assertCount(2, $backups);
        self::assertSame(200, $this->call('GET', "/class-editor/classes/{$doc['id']}/backups/{$backups[0]['id']}"));
        $fields = \Vezo\CatlynWorkspaceBundle\ClassEditor\ClassDocument::fields($this->json()['document']['layoutDefinitions']);
        self::assertSame(['sku'], array_keys($fields));
    }

    public function testPreviewDoesNotSave(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        self::assertSame(200, $this->call('POST', "/class-editor/classes/{$doc['id']}/preview", ['document' => self::withFields($doc, [self::field('draftOnly')])], $csrf), $this->body());

        self::assertArrayHasKey('draftOnly', $this->json()['schema']['fields']);
        self::assertNull(ClassDefinition::getById($doc['id'])->getFieldDefinition('draftOnly'));
    }

    public function testDeleteNeedsTheClassName(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        self::assertSame(422, $this->call('DELETE', "/class-editor/classes/{$doc['id']}", ['confirm' => 'nope'], $csrf));
        self::assertSame(200, $this->call('DELETE', "/class-editor/classes/{$doc['id']}", ['confirm' => $doc['name']], $csrf), $this->body());
        self::assertNull(ClassDefinition::getById($doc['id'], true));
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM catlyn_workspace_class_backup WHERE class_id = ? AND reason = 'delete'", [$doc['id']]));
        $this->db->executeStatement('DELETE FROM catlyn_workspace_class_backup WHERE class_id = ?', [$doc['id']]);
    }

    public function testANewClassCanBeBuiltFromAnExportFile(): void
    {
        $csrf = $this->login();
        $device = ClassDefinition::getByName('Device');
        $this->call('GET', "/class-editor/classes/{$device->getId()}/export");
        $file = json_decode($this->body(), true);

        $name = 'WsImport' . bin2hex(random_bytes(3));
        $this->classes[] = $name;
        self::assertSame(201, $this->call('POST', '/class-editor/classes', ['name' => $name, 'title' => '', 'document' => $file], $csrf), $this->body());
        $doc = $this->json()['class']['document'];
        self::assertSame($device->getTitle(), $doc['title'], 'the title comes from the file');
        $imported = ClassDefinition::getByName($name);
        self::assertSame(array_keys($device->getFieldDefinitions()), array_keys($imported->getFieldDefinitions()));
        self::assertContains('code', $this->columns($imported->getId()));

        // a broken file leaves no class behind
        $bad = 'WsBad' . bin2hex(random_bytes(3));
        $this->classes[] = $bad;
        $file['layoutDefinitions']['children'][] = self::field('class');
        self::assertSame(422, $this->call('POST', '/class-editor/classes', ['name' => $bad, 'document' => $file], $csrf));
        self::assertNull(ClassDefinition::getByName($bad));
    }

    public function testADeletedClassCanBeRestoredFromItsBackup(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, [self::field('sku')])], $csrf));
        self::assertSame(200, $this->call('DELETE', "/class-editor/classes/{$doc['id']}", ['confirm' => $doc['name']], $csrf));

        self::assertSame(200, $this->call('GET', '/class-editor/deleted'));
        $row = array_column($this->json()['classes'], null, 'name')[$doc['name']] ?? null;
        self::assertNotNull($row, 'the deleted class is listed');

        self::assertSame(201, $this->call('POST', "/class-editor/deleted/{$row['id']}/restore", [], $csrf), $this->body());
        $class = ClassDefinition::getByName($doc['name']);
        self::assertSame($doc['id'], (string) $class->getId(), 'the old id was free');
        self::assertNotNull($class->getFieldDefinition('sku'));

        self::assertSame(200, $this->call('GET', '/class-editor/deleted'));
        self::assertNotContains($doc['name'], array_column($this->json()['classes'], 'name'), 'a restored class is no longer listed');
        self::assertSame(404, $this->call('POST', "/class-editor/deleted/{$row['id']}/restore", [], $csrf));
    }

    public function testCodeSettingsMustNameExistingPhp(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        $bad = [
            'parentClass' => 'App\\Nope',
            'listingParentClass' => 'DateTime',
            'implementsInterfaces' => 'JsonSerializable, App\\NoInterface',
            'useTraits' => 'App\\NoTrait',
            'listingUseTraits' => 'DateTime',
            'linkGeneratorReference' => '@no.such.service',
            'previewGeneratorReference' => 'DateTime',
        ];
        self::assertSame(422, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $bad + $doc], $csrf));
        self::assertEqualsCanonicalizing(array_keys($bad), array_keys($this->json()['errors']));
        self::assertStringContainsString('App\\NoInterface', $this->json()['errors']['implementsInterfaces']);

        $good = ['parentClass' => '\\' . \Catlyn\Model\DataObject\Concrete::class, 'listingParentClass' => \Catlyn\Model\DataObject\Listing\Concrete::class];
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $good + $doc], $csrf), $this->body());

        $this->call('GET', '/class-editor/types');
        if (!$this->json()['encryption']) {
            $this->call('GET', "/class-editor/classes/{$doc['id']}");
            $doc = $this->json()['class']['document'];
            self::assertSame(422, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => ['encryption' => true] + $doc], $csrf));
            self::assertArrayHasKey('encryption', $this->json()['errors']);
        }
    }

    public function testSettingsThatNameOtherThingsMustNameOnesThatExist(): void
    {
        $csrf = $this->login();
        $doc = $this->create($csrf);
        $fields = [
            self::field('color', 'select') + ['optionsProviderType' => 'select_options', 'optionsProviderData' => 'NoSuchSet'],
            self::field('size', 'select') + ['optionsProviderType' => 'class', 'optionsProviderClass' => 'DateTime'],
            self::field('weight', 'quantityValue') + ['validUnits' => ['no-unit'], 'defaultUnit' => 'no-unit'],
            self::field('extras', 'fieldcollections') + ['allowedTypes' => ['NoSuchCollection']],
            self::field('links', 'advancedManyToManyObjectRelation') + ['allowedClassId' => 'NoSuchClass'],
        ];
        self::assertSame(422, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, $fields)], $csrf));
        $errors = array_map(static fn (string $k) => preg_replace('/^layout\.0\.\d+\./', '', $k), array_keys($this->json()['errors']));
        self::assertEqualsCanonicalizing(['optionsProviderData', 'optionsProviderClass', 'validUnits', 'defaultUnit', 'allowedTypes', 'allowedClassId'], $errors);

        $fields = [
            self::field('size', 'select') + ['optionsProviderType' => 'class', 'optionsProviderClass' => \Catlyn\Model\DataObject\ClassDefinition\DynamicOptionsProvider\CountryOptionsProvider::class],
            self::field('links', 'advancedManyToManyObjectRelation') + ['allowedClassId' => $doc['name']],
        ];
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => self::withFields($doc, $fields)], $csrf), $this->body());
    }

    /** A class with sku and name in a panel, saved; returns its document. */
    private function classWithFields(string $csrf): array
    {
        $doc = $this->create($csrf);
        $draft = self::withFields($doc, [self::field('sku'), self::field('name')]);
        self::assertSame(200, $this->call('PUT', "/class-editor/classes/{$doc['id']}", ['document' => $draft], $csrf), $this->body());

        return $this->json()['class']['document'];
    }

    public function testACustomLayoutStartsAsACopyAndMayOnlyShowFieldsOfTheClass(): void
    {
        $csrf = $this->login();
        $doc = $this->classWithFields($csrf);
        $base = "/class-editor/classes/{$doc['id']}/layouts";

        self::assertSame(201, $this->call('POST', $base, ['name' => 'Sales view'], $csrf), $this->body());
        $layout = $this->json()['layout'];
        self::assertSame('sales_view', $layout['id']);
        self::assertFalse($layout['default']);
        self::assertSame(['sku', 'name'], array_column($layout['layoutDefinitions']['children'][0]['children'], 'name'));
        self::assertSame(422, $this->call('POST', $base, ['name' => 'sales VIEW'], $csrf));
        self::assertArrayHasKey('name', $this->json()['errors']);

        // a new data field, a changed type and a field shown twice are refused
        $tree = $layout['layoutDefinitions'];
        $bad = $tree;
        $bad['children'][0]['children'][] = self::field('colour');
        $bad['children'][0]['children'][0]['fieldtype'] = 'textarea';
        $bad['children'][0]['children'][] = self::field('name');
        self::assertSame(422, $this->call('PUT', "$base/{$layout['id']}", ['layoutDefinitions' => $bad], $csrf), $this->body());
        self::assertEqualsCanonicalizing(['layout.0.0.fieldtype', 'layout.0.2.name', 'layout.0.3.name'], array_keys($this->json()['errors']));

        // overrides stay, the definition itself comes from the class; a panel may be added and a field left out
        $tree['children'][0]['children'][0]['noteditable'] = true;
        $tree['children'][0]['children'][0]['title'] = 'Article number';
        $tree['children'][0]['children'][0]['columnLength'] = 12;
        $tree['children'][] = ['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'Extra', 'title' => 'Extra', 'children' => []];
        array_pop($tree['children'][0]['children']);
        self::assertSame(200, $this->call('PUT', "$base/{$layout['id']}", ['name' => 'Sales', 'layoutDefinitions' => $tree, 'modificationDate' => $layout['modificationDate']], $csrf), $this->body());
        $saved = $this->json()['layout'];
        $sku = $saved['layoutDefinitions']['children'][0]['children'][0];
        self::assertSame('Sales', $saved['name']);
        self::assertSame(['Article number', true, 190], [$sku['title'], $sku['noteditable'], $sku['columnLength']]);
        self::assertCount(1, $saved['layoutDefinitions']['children'][0]['children']);
        self::assertSame('Extra', $saved['layoutDefinitions']['children'][1]['name']);

        self::assertSame(422, $this->call('PUT', "$base/{$layout['id']}", ['name' => 'Sales', 'modificationDate' => 1], $csrf));
        self::assertSame(200, $this->call('DELETE', "$base/{$layout['id']}", [], $csrf));
        self::assertSame(404, $this->call('GET', "$base/{$layout['id']}"));
        self::assertSame(200, $this->call('GET', $base));
        self::assertSame([], $this->json()['layouts']);
    }

    public function testWorkspacesOfferTheLayoutsOfEachClassButNotBrickLayouts(): void
    {
        $csrf = $this->login(['classes', 'users']);
        $doc = $this->classWithFields($csrf);
        $this->call('POST', "/class-editor/classes/{$doc['id']}/layouts", ['name' => 'Short'], $csrf);
        $short = (string) $this->json()['layout']['id'];
        $brick = ClassDefinition\CustomLayout::create(['name' => 'Brick part', 'classId' => $doc['id'], 'layoutDefinitions' => ClassDefinition\CustomLayout::getById($short)->getLayoutDefinitions()]);
        $brick->setId($short . '.brick.Specs');
        $brick->save();

        try {
            self::assertSame(200, $this->call('GET', '/access/meta'), $this->body());
            $ours = array_values(array_filter($this->json()['layouts'], static fn (array $l) => $l['classId'] === $doc['id']));
            self::assertSame([$doc['id'] . '_0', $doc['id'] . '_' . $short], array_column($ours, 'id'));
            self::assertTrue($ours[0]['main']);
        } finally {
            $brick->delete();
        }
    }

    public function testOnlyOneLayoutOfAClassIsTheDefault(): void
    {
        $csrf = $this->login();
        $doc = $this->classWithFields($csrf);
        $base = "/class-editor/classes/{$doc['id']}/layouts";
        $this->call('POST', $base, ['name' => 'One'], $csrf);
        $this->call('POST', $base, ['name' => 'Two', 'from' => 'one'], $csrf);

        self::assertSame(200, $this->call('PUT', "$base/one", ['default' => true], $csrf), $this->body());
        self::assertSame(200, $this->call('PUT', "$base/two", ['default' => true], $csrf), $this->body());
        $this->call('GET', $base);
        self::assertSame(['One' => false, 'Two' => true], array_column($this->json()['layouts'], 'default', 'name'));
        self::assertSame(422, $this->call('POST', $base, ['name' => 'Three', 'from' => 'missing'], $csrf));
    }

    public function testTheDefaultLayoutShapesTheFormAndTheSave(): void
    {
        $csrf = $this->login(['classes'], true);
        $doc = $this->classWithFields($csrf);
        $base = "/class-editor/classes/{$doc['id']}/layouts";
        $this->call('POST', $base, ['name' => 'Short'], $csrf);
        $tree = $this->json()['layout']['layoutDefinitions'];
        $tree['children'][0]['children'] = [['noteditable' => true, 'title' => 'Article number'] + $tree['children'][0]['children'][0]];
        self::assertSame(200, $this->call('PUT', "$base/short", ['layoutDefinitions' => $tree, 'default' => true], $csrf), $this->body());

        // the form follows the default layout: sku read-only and renamed, name not there
        self::assertSame(200, $this->call('GET', "/classes/{$doc['name']}/new"), $this->body());
        $form = $this->json();
        self::assertSame('short', $form['layoutId']);
        self::assertSame(['sku'], array_keys($form['fields']));
        self::assertSame('Article number', $form['fields']['sku']['title']);
        self::assertSame(['view' => true, 'edit' => false, 'reason' => 'readonly'], $form['fields']['sku']['access']);

        // the server holds to it as well, while the main layout still allows both fields
        self::assertSame(422, $this->call('POST', "/classes/{$doc['name']}/objects", ['parentId' => 1, 'key' => 'lay-1', 'values' => ['name' => 'x', 'sku' => 'y']], $csrf));
        self::assertSame(['name', 'sku'], array_keys($this->json()['errors']));
        self::assertSame(201, $this->call('POST', "/classes/{$doc['name']}/objects", ['parentId' => 1, 'key' => 'lay-2', 'layout' => '0', 'values' => ['name' => 'x', 'sku' => 'y']], $csrf), $this->body());
    }

    public function testAWorkspaceLayoutBindsTheSaveForUsersLimitedToIt(): void
    {
        $csrf = $this->login(['classes'], true);
        $doc = $this->classWithFields($csrf);
        $base = "/class-editor/classes/{$doc['id']}/layouts";
        $this->call('POST', $base, ['name' => 'Short'], $csrf);
        $tree = $this->json()['layout']['layoutDefinitions'];
        $tree['children'][0]['children'] = [['noteditable' => true] + $tree['children'][0]['children'][0]];
        self::assertSame(200, $this->call('PUT', "$base/short", ['layoutDefinitions' => $tree], $csrf), $this->body());
        self::assertSame(201, $this->call('POST', "/classes/{$doc['name']}/objects", ['parentId' => 1, 'key' => 'ws-lay-' . bin2hex(random_bytes(3)), 'values' => ['name' => 'a', 'sku' => 'b']], $csrf), $this->body());
        $id = $this->json()['id'] ?? $this->json()['object']['id'];

        // an editor whose workspace allows only the short layout
        $user = User::create(['parentId' => 0, 'name' => 'ws-layout-' . bin2hex(random_bytes(4)), 'password' => null, 'active' => true, 'admin' => false]);
        $user->setPermissions([Permissions::ACCESS, 'objects']);
        $ws = new User\Workspace\DataObject();
        $ws->setValues(['cpath' => '/', 'cid' => 1, 'list' => true, 'view' => true, 'save' => true, 'publish' => true, 'layouts' => $doc['id'] . '_short']);
        $user->setWorkspacesObject([$ws]);
        $user->save();
        $this->users[] = $user;
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);
        $csrf = $m[1] ?? '';

        self::assertSame(200, $this->call('GET', "/objects/$id"), $this->body());
        self::assertSame('short', $this->json()['layoutId']);
        self::assertSame(['sku'], array_keys($this->json()['fields']));

        foreach ([null, '0', '-1'] as $asked) {
            $body = ['values' => ['name' => 'changed', 'sku' => 'changed']] + ($asked === null ? [] : ['layout' => $asked]);
            self::assertSame(422, $this->call('PUT', "/objects/$id", $body, $csrf), (string) $asked);
            self::assertSame(['name', 'sku'], array_keys($this->json()['errors']));
        }
        $object = \Catlyn\Model\DataObject\Concrete::getById($id, ['force' => true]);
        self::assertSame(['a', 'b'], [$object->get('name'), $object->get('sku')]);
    }
}
