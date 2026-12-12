<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Symfony\Component\Yaml\Yaml;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigRepository;
use Vezo\CatlynWorkspaceBundle\Config\ConfigTransfer;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\Settings\WorkspaceSettings;

/** The workspace configuration as a YAML file, exported and imported. */
final class ConfigTransferTest extends IntegrationTestCase
{
    private string $csrf = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->service(ChannelRepository::class)->replace([['code' => 'shop', 'name' => 'Shop', 'locales' => []]]);
        $this->service(WorkspaceSettings::class)->reset();
    }

    private function login(array $permissions): void
    {
        $user = User::create(['parentId' => 0, 'name' => 'xfer-' . bin2hex(random_bytes(4)), 'active' => true, 'admin' => false]);
        $user->setPermissions([Permissions::ACCESS, ...$permissions]);
        $user->save();
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);
        $this->csrf = $m[1] ?? '';
    }

    private function post(string $path, string $yaml): int
    {
        $this->client->request('POST', $this->url('/api/v1' . $path), [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $this->csrf,
        ], json_encode(['yaml' => $yaml]));

        return $this->client->getResponse()->getStatusCode();
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function exported(): array
    {
        $this->client->request('GET', $this->url('/api/v1/settings/transfer'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('attachment;', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        return Yaml::parse((string) $this->client->getResponse()->getContent())[ConfigTransfer::ROOT];
    }

    private function title(): string
    {
        return $this->service(WorkspaceSettings::class)->get('title');
    }

    public function testTheFileNamesClassesAndBringsTheConfigurationBack(): void
    {
        $product = $this->service(SchemaProvider::class)->getByName('Product');
        $provider = $this->service(ClassConfigProvider::class);
        $provider->save($product, $provider->get($product), null);
        $this->service(RuleRepository::class)->replace($product['class']['id'], [
            ['channel' => 'shop', 'locale' => '*', 'fields' => [['field' => 'name', 'weight' => 3]]],
        ]);
        $this->service(WorkspaceSettings::class)->save(['title' => 'Exported PIM']);

        $transfer = $this->service(ConfigTransfer::class);
        $yaml = $transfer->exportYaml();
        $doc = Yaml::parse($yaml)[ConfigTransfer::ROOT];
        self::assertSame(['title' => 'Exported PIM'], $doc['settings']);
        self::assertSame([['code' => 'shop', 'name' => 'Shop', 'icon' => null, 'locales' => []]], $doc['channels']);
        self::assertArrayHasKey('Product', $doc['classes']);
        self::assertSame([['channel' => 'shop', 'locale' => '*', 'fields' => [['field' => 'name', 'weight' => 3]]]], $doc['completeness']['Product']);

        // lose all of it, then import the file
        $this->service(ClassConfigRepository::class)->delete($product['class']['id']);
        $this->service(RuleRepository::class)->replace($product['class']['id'], []);
        $this->service(WorkspaceSettings::class)->reset();
        $this->service(ChannelRepository::class)->replace([['code' => 'print', 'name' => 'Print', 'locales' => ['en']]]);

        $result = $transfer->apply($transfer->parse($yaml), null, false);

        $changes = array_map(static fn ($c) => implode(' ', $c), $result['changes']);
        sort($changes);
        self::assertSame([
            'channels print removed', 'channels shop added', 'classes Product added', 'completeness Product added', 'settings title added',
        ], $changes);
        self::assertSame('Exported PIM', $this->title());
        self::assertNotNull($this->service(ClassConfigRepository::class)->find($product['class']['id']));
        self::assertSame(['shop'], array_column($this->service(ChannelRepository::class)->all(), 'code'));
        self::assertGreaterThan(0, $result['rebuilt']);

        // the same file again changes nothing
        self::assertSame([], $transfer->apply($transfer->parse($yaml), null, false)['changes']);
    }

    public function testAPreviewShowsTheChangesAndSavesNothing(): void
    {
        $this->login([Permissions::MANAGE_SETTINGS, Permissions::CONFIGURE]);
        $doc = $this->exported();
        $doc['settings'] = ['title' => 'Previewed'];
        $yaml = Yaml::dump([ConfigTransfer::ROOT => $doc], 10);
        $before = $this->title();

        self::assertSame(200, $this->post('/settings/transfer/preview', $yaml));
        self::assertSame([['section' => 'settings', 'name' => 'title', 'action' => 'added']], $this->json()['changes']);
        self::assertFalse($this->json()['applied']);
        self::assertSame($before, $this->title());

        self::assertSame(200, $this->post('/settings/transfer', $yaml));
        self::assertTrue($this->json()['applied']);
        self::assertSame('Previewed', $this->title());
    }

    public function testAnInvalidPartWritesNothing(): void
    {
        $this->login([Permissions::MANAGE_SETTINGS, Permissions::CONFIGURE]);
        $yaml = Yaml::dump([ConfigTransfer::ROOT => [
            'settings' => ['title' => 'Half imported'],
            'channels' => [['code' => 'Not a code!', 'name' => 'Bad']],
        ]]);

        self::assertSame(422, $this->post('/settings/transfer', $yaml));
        self::assertArrayHasKey('channels', $this->json()['errors']);
        self::assertNotSame('Half imported', $this->title());
        self::assertSame(['shop'], array_column($this->service(ChannelRepository::class)->all(), 'code'));

        self::assertSame(422, $this->post('/settings/transfer', "catlyn_workspace: [unclosed\n"));
        self::assertArrayHasKey('file', $this->json()['errors']);
        self::assertSame(422, $this->post('/settings/transfer', "something_else: {}\n"));
        self::assertArrayHasKey('file', $this->json()['errors']);
    }

    public function testClassesInTheFileAreLeftOutWhenTheInstallationHasNone(): void
    {
        $transfer = $this->service(ConfigTransfer::class);
        $result = $transfer->apply(['classes' => ['NoSuchClass' => ['grid' => []]], 'completeness' => ['NoSuchClass' => []]], null, true);

        self::assertSame(['NoSuchClass'], $result['skipped']);
        self::assertSame([], $result['changes']);
    }

    public function testTheTransferNeedsTheSettingsPermission(): void
    {
        $this->login([Permissions::CONFIGURE]);
        $this->client->request('GET', $this->url('/api/v1/settings/transfer'));
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertSame(403, $this->post('/settings/transfer/preview', "catlyn_workspace: {}\n"));
    }

    public function testASettingsManagerMovesOnlyTheSettings(): void
    {
        $this->login([Permissions::MANAGE_SETTINGS]);
        $doc = $this->exported();
        self::assertSame(['version', 'settings'], array_keys($doc));

        $yaml = Yaml::dump([ConfigTransfer::ROOT => ['settings' => ['title' => 'Mine'], 'channels' => [['code' => 'web', 'name' => 'Web']]]]);
        self::assertSame(422, $this->post('/settings/transfer', $yaml));
        self::assertArrayHasKey('channels', $this->json()['errors']);
        self::assertNotSame('Mine', $this->title());
    }

    public function testFilesFromTheOlderClassExportStillImport(): void
    {
        $transfer = $this->service(ConfigTransfer::class);
        self::assertSame(['classes' => ['Product' => ['grid' => []]]], $transfer->parse(Yaml::dump([ConfigTransfer::LEGACY_ROOT => ['Product' => ['grid' => []]]])));

        $this->expectException(ValidationFailed::class);
        $transfer->parse(str_repeat('x', 2_000_001));
    }
}
