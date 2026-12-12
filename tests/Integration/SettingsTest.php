<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\Settings\WorkspaceSettings;

/** Workspace settings changed at runtime, and the user's own account. */
final class SettingsTest extends IntegrationTestCase
{
    private const PASSWORD = 'Start-Pass-2026';

    private function login(array $permissions = [], bool $admin = false): array
    {
        $user = User::create(['parentId' => 0, 'name' => 'settings-' . bin2hex(random_bytes(4)), 'active' => true, 'admin' => $admin]);
        $user->setPassword(Authentication::getPasswordHash($user->getName(), self::PASSWORD));
        $user->setPermissions([Permissions::ACCESS, ...$permissions]);
        $user->save();
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);

        return [$user, $m[1] ?? ''];
    }

    private function call(string $method, string $path, ?array $body = null, string $csrf = ''): int
    {
        $this->client->request($method, $this->url('/api/v1' . $path), [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $csrf,
        ], $body === null ? null : json_encode($body));

        return $this->client->getResponse()->getStatusCode();
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testSettingsNeedTheirPermission(): void
    {
        $this->login();
        self::assertSame(403, $this->call('GET', '/settings'));
    }

    public function testAnAdminOverridesTheBundleConfigAndGoesBack(): void
    {
        [, $csrf] = $this->login([Permissions::MANAGE_SETTINGS]);
        self::assertSame(200, $this->call('GET', '/settings'));
        $state = $this->json();
        self::assertSame([], $state['changed']);
        self::assertSame($state['defaults']['title'], $state['values']['title']);

        $values = ['title' => 'Acme PIM', 'password_policy' => ['min_length' => 14, 'symbol' => true, 'uppercase' => true, 'lowercase' => true, 'digit' => true], 'default_page_size' => $state['defaults']['default_page_size']];
        self::assertSame(200, $this->call('PUT', '/settings', ['values' => $values], $csrf));
        self::assertSame(['title', 'password_policy'], $this->json()['changed'], 'a value equal to the default is not stored');
        self::assertSame('Acme PIM', $this->json()['values']['title']);

        $settings = $this->service('catlyn_workspace.settings');
        self::assertInstanceOf(WorkspaceSettings::class, $settings);
        self::assertSame('Acme PIM', $settings->get('title'));
        self::assertSame(14, $settings->get('password_policy')['min_length']);

        self::assertSame(422, $this->call('PUT', '/settings', ['values' => ['default_page_size' => 5, 'upload_folder' => 'no-slash', 'title' => '']], $csrf));
        self::assertEqualsCanonicalizing(['default_page_size', 'upload_folder', 'title'], array_keys($this->json()['errors']));

        self::assertSame(200, $this->call('DELETE', '/settings', ['keys' => ['title']], $csrf));
        self::assertSame(['password_policy'], $this->json()['changed']);
        self::assertSame(200, $this->call('DELETE', '/settings', [], $csrf));
        self::assertSame([], $this->json()['changed']);
    }

    public function testTheThemeIsCheckedAndReachesThePage(): void
    {
        [, $csrf] = $this->login([Permissions::MANAGE_SETTINGS]);
        $this->call('GET', '/settings');
        $theme = $this->json()['defaults']['theme'];

        $bad = ['action' => 'blue', 'accent' => '#00d4ff', 'logo' => 'javascript:alert(1)'] + $theme;
        self::assertSame(422, $this->call('PUT', '/settings', ['values' => ['theme' => $bad]], $csrf));
        self::assertArrayHasKey('theme', $this->json()['errors']);

        $good = ['action' => '#0f766e', 'logo' => '/media/acme.svg', 'favicon' => ''] + $theme;
        self::assertSame(200, $this->call('PUT', '/settings', ['values' => ['theme' => $good]], $csrf));
        self::assertSame('#0f766e', $this->json()['values']['theme']['action']);
        self::assertNull($this->json()['values']['theme']['favicon'], 'an empty logo means the built-in one');

        $this->client->request('GET', $this->url('/'));
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('--c-action:#0f766e', $html);
        self::assertStringContainsString('/media/acme.svg', $html);

        self::assertSame(200, $this->call('DELETE', '/settings', ['keys' => ['theme']], $csrf));
    }

    public function testTheAccountHoldsTheProfile(): void
    {
        [$user, $csrf] = $this->login();
        self::assertSame(200, $this->call('GET', '/account'));
        self::assertSame($user->getName(), $this->json()['account']['name']);
        self::assertFalse($this->json()['account']['twoFactor']['enabled']);

        self::assertSame(422, $this->call('PUT', '/account', ['email' => 'nope', 'language' => 'xx'], $csrf));
        self::assertEqualsCanonicalizing(['email', 'language'], array_keys($this->json()['errors']));
        self::assertSame(200, $this->call('PUT', '/account', ['firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => 'ada@example.com', 'language' => 'de'], $csrf));
        $saved = User::getById($user->getId(), true);
        self::assertSame(['Ada', 'Lovelace', 'ada@example.com', 'de'], [$saved->getFirstname(), $saved->getLastname(), $saved->getEmail(), $saved->getLanguage()]);
    }

    public function testTwoFactorIsSetUpWithACodeAndTurnedOffWithThePassword(): void
    {
        [$user, $csrf] = $this->login();
        self::assertSame(422, $this->call('POST', '/account/2fa', ['code' => '123456'], $csrf), 'no set-up started');

        self::assertSame(200, $this->call('POST', '/account/2fa/setup', [], $csrf));
        $setup = $this->json();
        self::assertStringStartsWith('data:image/svg+xml', $setup['qr']);
        self::assertStringStartsWith('otpauth://totp/', $setup['uri']);
        self::assertFalse((bool) User::getById($user->getId(), true)->getTwoFactorAuthentication('enabled'), 'nothing saved before the code is confirmed');

        self::assertSame(422, $this->call('POST', '/account/2fa', ['code' => '000000'], $csrf));
        self::assertSame(200, $this->call('POST', '/account/2fa', ['code' => \OTPHP\TOTP::createFromSecret($setup['secret'])->now()], $csrf));
        self::assertTrue($this->json()['account']['twoFactor']['enabled']);
        self::assertSame($setup['secret'], User::getById($user->getId(), true)->getTwoFactorAuthentication('secret'));

        self::assertSame(422, $this->call('DELETE', '/account/2fa', ['password' => 'wrong'], $csrf));
        self::assertSame(200, $this->call('DELETE', '/account/2fa', ['password' => self::PASSWORD], $csrf));
        self::assertFalse($this->json()['account']['twoFactor']['enabled']);

        $user = User::getById($user->getId(), true);
        $user->setTwoFactorAuthentication('required', true);
        $user->save();
        self::assertSame(422, $this->call('DELETE', '/account/2fa', ['password' => self::PASSWORD], $csrf), 'required by an admin');
    }
}
