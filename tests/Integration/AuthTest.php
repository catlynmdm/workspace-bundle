<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Vezo\CatlynWorkspaceBundle\Database\ClassicAdminAccess;
use Vezo\CatlynWorkspaceBundle\Security\LoginTarget;
use Vezo\CatlynWorkspaceBundle\Security\PasswordReset;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * The workspace login, its own firewall next to the admin one, the /admin rule,
 * password reset, menu and preferences.
 */
final class AuthTest extends IntegrationTestCase
{
    private const PASSWORD = 'Correct-Horse-7';

    private function user(array $permissions, bool $admin = false): User
    {
        $name = 'auth-test-' . bin2hex(random_bytes(4));
        $user = User::create([
            'parentId' => 0,
            'name' => $name,
            'password' => Authentication::getPasswordHash($name, self::PASSWORD),
            'email' => "$name@example.test",
            'active' => true,
            'admin' => $admin,
        ]);
        $user->setPermissions($permissions);
        $user->save();

        return $user;
    }

    private function loginToken(): string
    {
        $this->client->request('GET', $this->url('/login'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        preg_match('/"loginCsrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);

        return $m[1] ?? '';
    }

    private function post(string $path, array $body, string $csrf): array
    {
        $this->client->request('POST', $this->url('/api/v1' . $path), [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CATLYN_CSRF_TOKEN' => $csrf,
        ], json_encode($body));
        $response = $this->client->getResponse();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    }

    private function signIn(string $name, string $password, ?string $csrf = null): array
    {
        return $this->post('/auth/login', ['username' => $name, 'password' => $password], $csrf ?? $this->loginToken());
    }

    public function testPagesSendSignedOutUsersToTheWorkspaceLogin(): void
    {
        $this->client->request('GET', $this->url('/classes/Product'));
        $response = $this->client->getResponse();
        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith($this->url('/login'), (string) $response->headers->get('Location'));
        self::assertStringContainsString('redirect=', (string) $response->headers->get('Location'));
    }

    public function testSignInWorksAndErrorsStayGeneric(): void
    {
        $user = $this->user([Permissions::ACCESS, 'objects']);
        $csrf = $this->loginToken();

        [$wrongPassword, $body1] = $this->signIn($user->getName(), 'nope', $csrf);
        [$unknownUser, $body2] = $this->signIn('nobody-' . bin2hex(random_bytes(4)), 'nope', $csrf);
        self::assertSame([401, 401], [$wrongPassword, $unknownUser]);
        self::assertSame($body1, $body2, 'unknown users look the same as wrong passwords');

        [$status, $body] = $this->signIn($user->getName(), self::PASSWORD, 'forged');
        self::assertSame([401, 'csrf'], [$status, $body['error']]);

        [$status, $body] = $this->signIn($user->getName(), self::PASSWORD, $csrf);
        self::assertSame(200, $status);
        self::assertSame($this->url('/'), $body['redirect']);

        $this->client->request('GET', $this->url('/'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), substr((string) $this->client->getResponse()->getContent(), 0, 3000));
        self::assertStringContainsString('"name":"' . $user->getName() . '"', (string) $this->client->getResponse()->getContent());
    }

    public function testSignInGoesBackToTheRequestedPageButNotOutside(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $csrf = $this->loginToken();
        [, $body] = $this->post('/auth/login', ['username' => $user->getName(), 'password' => self::PASSWORD, 'redirect' => 'https://evil.test/x'], $csrf);
        self::assertSame($this->url('/'), $body['redirect']);

        $target = $this->service(LoginTarget::class);
        self::assertTrue($target->isSafe($this->url('/classes/Device?locale=de')));
        foreach (['//evil.test', 'https://evil.test', '/admin', $this->url('/login'), $this->url('/api/v1/menu')] as $unsafe) {
            self::assertFalse($target->isSafe($unsafe), $unsafe);
        }
    }

    public function testTwoFactorUsesTheAdminSecret(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $secret = \OTPHP\TOTP::generate()->getSecret();
        $user->setTwoFactorAuthentication(['enabled' => true, 'required' => false, 'secret' => $secret, 'type' => 'google']);
        $user->save();

        [$status, $body] = $this->signIn($user->getName(), self::PASSWORD);
        self::assertSame([200, true], [$status, $body['twoFactor'] ?? null]);

        // halfway through, the app and API stay closed
        $this->client->request('GET', $this->url('/api/v1/menu'), [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(401, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', $this->url('/login/2fa'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        preg_match('/"twoFactorCsrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);
        $check = function (string $code) use ($m): array {
            $this->client->request('POST', $this->url('/login/2fa-check'), ['_auth_code' => $code, '_csrf_token' => $m[1]], [], ['HTTP_ACCEPT' => 'application/json']);

            return [$this->client->getResponse()->getStatusCode(), json_decode((string) $this->client->getResponse()->getContent(), true)];
        };

        self::assertSame([401, 'invalid_code'], [$check('000000')[0], $check('000000')[1]['error']]);
        [$status, $body] = $check(\OTPHP\TOTP::createFromSecret($secret)->now());
        self::assertSame(200, $status);
        self::assertSame($this->url('/'), $body['redirect']);

        $this->client->request('GET', $this->url('/api/v1/menu'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testUsersWithoutWorkspaceAccessAreTold(): void
    {
        $user = $this->user(['objects']);
        [$status, $body] = $this->signIn($user->getName(), self::PASSWORD);
        self::assertSame([403, 'no_access'], [$status, $body['error']]);
    }

    public function testSignInIsThrottled(): void
    {
        // the test kernel empties its cache between requests, so check the limiter itself
        $factory = self::getContainer()->get('limiter._login_local_catlyn_workspace');
        $limiter = $factory->create('throttle-' . bin2hex(random_bytes(4)));
        $accepted = 0;
        while ($limiter->consume()->isAccepted() && $accepted < 10) {
            $accepted++;
        }
        self::assertSame(5, $accepted);
    }

    public function testTheWorkspaceSharesTheAdminSignIn(): void
    {
        // one session context, so app pages under /admin open without a second login
        $user = $this->user([Permissions::ACCESS, Permissions::CLASSIC_ADMIN, 'objects']);
        $this->client->loginUser(new SecurityUser($user), 'catlyn_admin');
        $this->client->request('GET', $this->url('/api/v1/menu'));
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), 'an admin session is also a workspace session');
    }

    public function testClassicAdminNeedsItsPermission(): void
    {
        $without = $this->user([Permissions::ACCESS, 'objects']);
        $this->client->loginUser(new SecurityUser($without), 'catlyn_admin');
        $this->client->request('GET', '/admin/');
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString($this->url('/'), (string) $this->client->getResponse()->getContent());
        // signing out of the admin still works
        $this->client->request('GET', '/admin/login');
        self::assertNotSame(403, $this->client->getResponse()->getStatusCode());

        $this->client->getCookieJar()->clear();
        $with = $this->user([Permissions::CLASSIC_ADMIN]);
        $this->client->loginUser(new SecurityUser($with), 'catlyn_admin');
        $this->client->request('GET', '/admin/');
        self::assertNotSame(403, $this->client->getResponse()->getStatusCode());

        $this->client->getCookieJar()->clear();
        $admin = $this->user([], admin: true);
        $this->client->loginUser(new SecurityUser($admin), 'catlyn_admin');
        $this->client->request('GET', '/admin/');
        self::assertNotSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testExistingUsersAndRolesGetClassicAccessOnce(): void
    {
        $this->db->executeStatement('DELETE FROM users_permission_definitions WHERE `key` = ?', [Permissions::CLASSIC_ADMIN]);
        $user = $this->user(['objects']);
        $this->db->insert('users', ['parentId' => 0, 'type' => 'role', 'name' => 'auth-role-' . bin2hex(random_bytes(4)), 'permissions' => '']);
        $role = (int) $this->db->lastInsertId();

        self::assertTrue(ClassicAdminAccess::install($this->db));
        $permissionsOf = fn (int $id) => (string) $this->db->fetchOne('SELECT permissions FROM users WHERE id = ?', [$id]);
        self::assertSame('objects,' . Permissions::CLASSIC_ADMIN, $permissionsOf($user->getId()));
        self::assertSame(Permissions::CLASSIC_ADMIN, $permissionsOf($role));

        // later runs leave people alone, so an admin can take it away again
        $this->db->executeStatement('UPDATE users SET permissions = ? WHERE id = ?', ['objects', $user->getId()]);
        self::assertFalse(ClassicAdminAccess::install($this->db));
        self::assertSame('objects', $permissionsOf($user->getId()));
    }

    public function testPasswordResetLinksWorkOnceAndFollowThePolicy(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $token = $this->service(PasswordReset::class)->createToken($user);
        $csrf = $this->loginToken();

        $this->client->request('GET', $this->url('/api/v1/auth/reset/' . $token));
        self::assertTrue(json_decode((string) $this->client->getResponse()->getContent(), true)['valid']);

        [$status, $body] = $this->post('/auth/reset', ['token' => $token, 'password' => 'short'], $csrf);
        self::assertSame([422, 'policy'], [$status, $body['error']]);
        self::assertContains('min_length', $body['violations']);

        self::assertSame(200, $this->post('/auth/reset', ['token' => $token, 'password' => 'New-Password-42'], $csrf)[0]);
        self::assertSame(400, $this->post('/auth/reset', ['token' => $token, 'password' => 'Other-Password-42'], $csrf)[0], 'a link works once');
        self::assertSame(400, $this->post('/auth/reset', ['token' => 'made-up', 'password' => 'Other-Password-42'], $csrf)[0]);

        self::assertSame(200, $this->signIn($user->getName(), 'New-Password-42', $csrf)[0]);
    }

    public function testExpiredResetLinksAreRefused(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $token = $this->service(PasswordReset::class)->createToken($user);
        $this->db->executeStatement('UPDATE catlyn_workspace_password_reset SET expires_at = ? WHERE user_id = ?', [time() - 1, $user->getId()]);

        self::assertNull($this->service(PasswordReset::class)->find($token));
    }

    public function testForgotPasswordAnswersTheSameForEveryone(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $csrf = $this->loginToken();
        $known = $this->post('/auth/forgot', ['username' => $user->getName()], $csrf);
        $unknown = $this->post('/auth/forgot', ['username' => 'nobody-' . bin2hex(random_bytes(4))], $csrf);
        self::assertSame($known, $unknown);
        self::assertSame(403, $this->post('/auth/forgot', ['username' => $user->getName()], 'forged')[0]);
    }

    public function testMenuFollowsPermissionsAndListsEveryClass(): void
    {
        $this->client->loginUser(new SecurityUser($this->user([Permissions::ACCESS])), $this->firewallContext());
        $this->client->request('GET', $this->url('/api/v1/menu'));
        $ids = array_merge(...array_map(static fn ($s) => array_column($s['items'], 'id'), json_decode((string) $this->client->getResponse()->getContent(), true)['sections']));
        self::assertSame(['dashboard'], $ids, 'no object rights: no classes, no settings');

        $this->client->getCookieJar()->clear();
        $this->client->loginUser(new SecurityUser($this->user([Permissions::ACCESS, 'objects', Permissions::CONFIGURE])), $this->firewallContext());
        $this->client->request('GET', $this->url('/api/v1/menu'));
        $sections = json_decode((string) $this->client->getResponse()->getContent(), true)['sections'];
        self::assertSame(['overview', 'products', 'configuration'], array_column($sections, 'id'));
        $classes = array_column($sections[1]['items'], 'count', 'id');
        self::assertArrayHasKey('class:Product', $classes);
        self::assertArrayHasKey('class:Device', $classes);
        self::assertSame(0, $classes['class:Device'], 'no workspace entries, so nothing to count');
    }

    public function testPreferencesAreCheckedAndSaved(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);
        $put = function (string $name, mixed $value, string $csrf) {
            $this->client->request('PUT', $this->url('/api/v1/preferences/' . $name), [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $csrf,
            ], json_encode(['value' => $value]));

            return $this->client->getResponse()->getStatusCode();
        };

        self::assertSame(403, $put('sidebar', 'collapsed', 'forged'));
        self::assertSame(404, $put('anything', 1, $m[1]));
        self::assertSame(400, $put('sidebar', 'sideways', $m[1]));
        self::assertSame(400, $put('lastPath', 'https://evil.test', $m[1]));
        self::assertSame(200, $put('sidebar', 'collapsed', $m[1]));
        self::assertSame(200, $put('lastPath', $this->url('/classes/Device'), $m[1]));

        $this->client->request('GET', $this->url('/'));
        self::assertStringContainsString('"sidebar":"collapsed"', (string) $this->client->getResponse()->getContent());

        // the next sign-in lands on the last page
        $this->client->getCookieJar()->clear();
        self::assertSame($this->url('/classes/Device'), $this->signIn($user->getName(), self::PASSWORD)[1]['redirect']);
    }

    public function testThePageCanAskForTheCurrentTokens(): void
    {
        $user = $this->user([Permissions::ACCESS]);
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $old);

        $this->client->request('GET', $this->url('/api/v1/account/tokens'), [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $tokens = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertNotEmpty($tokens['logoutToken']);
        // the same tokens the page got: the session's current ones
        self::assertSame($old[1], $tokens['csrfToken']);

        $this->client->request('PUT', $this->url('/api/v1/preferences/sidebar'), [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $tokens['csrfToken'],
        ], json_encode(['value' => 'collapsed']));
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $this->client->request('POST', $this->url('/logout'), ['_csrf_token' => $tokens['logoutToken']]);
        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        $this->client->request('GET', $this->url('/api/v1/account/tokens'), [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(401, $this->client->getResponse()->getStatusCode());
    }
}
