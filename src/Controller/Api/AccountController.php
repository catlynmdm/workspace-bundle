<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Bundle\AdminBundle\Security\CsrfProtectionHandler;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Google\GoogleAuthenticatorInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Vezo\CatlynWorkspaceBundle\Apps\AppManager;
use Vezo\CatlynWorkspaceBundle\Security\PasswordPolicy;
use Vezo\CatlynWorkspaceBundle\UiLanguages;

/** The signed-in user's own account: profile, two-factor sign-in. Password: see AuthController. */
class AccountController extends AbstractApiController
{
    private const PENDING_SECRET = '_catlyn_workspace_2fa_pending';

    public function __construct(private GoogleAuthenticatorInterface $totp, private PasswordPolicy $policy, private ?AppManager $apps = null)
    {
    }

    #[Route('/account', name: 'catlyn_workspace_api_account', methods: ['GET'])]
    public function show(Request $request): JsonResponse
    {
        return $this->ok(['account' => $this->document($this->account($request))]);
    }

    #[Route('/account', name: 'catlyn_workspace_api_account_save', methods: ['PUT'])]
    public function save(Request $request): JsonResponse
    {
        $user = $this->account($request);
        $data = $this->body($request);
        $errors = [];
        $email = trim((string) ($data['email'] ?? $user->getEmail()));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        // a public demo keeps the stored language; the workspace follows the browser there
        $language = $this->apps?->languageLocked()
            ? (string) $user->getLanguage()
            : (string) ($data['language'] ?? $user->getLanguage());
        if (!in_array($language, UiLanguages::SUPPORTED, true)) {
            $errors['language'] = 'Choose one of the available languages.';
        }
        if ($errors) {
            return $this->ok(['error' => 'validation', 'errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user->setFirstname(trim((string) ($data['firstname'] ?? $user->getFirstname())));
        $user->setLastname(trim((string) ($data['lastname'] ?? $user->getLastname())));
        $user->setEmail($email);
        $user->setLanguage($language);
        $user->save();

        return $this->ok(['account' => $this->document($user)]);
    }

    /**
     * The session's current tokens. Signing in elsewhere in the same browser (the classic
     * admin) renews them, so the page asks again instead of failing with a stale one.
     */
    #[Route('/account/tokens', name: 'catlyn_workspace_api_account_tokens', methods: ['GET'])]
    public function tokens(Request $request, CsrfProtectionHandler $csrf, CsrfTokenManagerInterface $tokens): JsonResponse
    {
        $this->account($request);

        return $this->ok([
            'csrfToken' => $csrf->getCsrfToken($request->getSession()),
            'logoutToken' => $tokens->getToken('catlyn_workspace_logout')->getValue(),
        ]);
    }

    /** A new secret to scan; it only takes effect once a code from it is confirmed. */
    #[Route('/account/2fa/setup', name: 'catlyn_workspace_api_account_2fa_setup', methods: ['POST'])]
    public function setupTwoFactor(Request $request): JsonResponse
    {
        $user = $this->account($request);
        $secret = $this->totp->generateSecret();
        $request->getSession()->set(self::PENDING_SECRET, $secret);
        $uri = $this->totp->getQRContent($this->withSecret($user, $secret));
        $qr = (new Builder(writer: new SvgWriter(), data: $uri, size: 200, margin: 8))->build();

        return $this->ok(['secret' => $secret, 'uri' => $uri, 'qr' => $qr->getDataUri()]);
    }

    #[Route('/account/2fa', name: 'catlyn_workspace_api_account_2fa_enable', methods: ['POST'])]
    public function enableTwoFactor(Request $request): JsonResponse
    {
        $user = $this->account($request);
        $secret = (string) $request->getSession()->get(self::PENDING_SECRET, '');
        $code = preg_replace('/\s+/', '', (string) ($this->body($request)['code'] ?? ''));
        if ($secret === '') {
            return $this->ok(['error' => 'validation', 'errors' => ['code' => 'Start the set-up again.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$this->totp->checkCode($this->withSecret($user, $secret), (string) $code)) {
            return $this->ok(['error' => 'validation', 'errors' => ['code' => 'That code is not right. Check the time on your phone and try again.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user->setTwoFactorAuthentication('enabled', true);
        $user->setTwoFactorAuthentication('type', 'google');
        $user->setTwoFactorAuthentication('secret', $secret);
        $user->save();
        $request->getSession()->remove(self::PENDING_SECRET);

        return $this->ok(['account' => $this->document($user)]);
    }

    /** Turning it off needs the password; an admin may require it for a user. */
    #[Route('/account/2fa', name: 'catlyn_workspace_api_account_2fa_disable', methods: ['DELETE'])]
    public function disableTwoFactor(Request $request): JsonResponse
    {
        $user = $this->account($request);
        if ($user->getTwoFactorAuthentication('required')) {
            return $this->ok(['error' => 'validation', 'errors' => ['_' => 'An administrator requires two-factor sign-in for your account.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!Authentication::verifyPassword($user, (string) ($this->body($request)['password'] ?? ''))) {
            return $this->ok(['error' => 'validation', 'errors' => ['password' => 'The password is not right.']], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user->setTwoFactorAuthentication('enabled', false);
        $user->setTwoFactorAuthentication('secret', '');
        $user->save();

        return $this->ok(['account' => $this->document($user)]);
    }

    private function document(User $user): array
    {
        return [
            'name' => $user->getName(),
            'firstname' => (string) $user->getFirstname(),
            'lastname' => (string) $user->getLastname(),
            'email' => (string) $user->getEmail(),
            'language' => $user->getLanguage() ?: 'en',
            'admin' => $user->isAdmin(),
            'twoFactor' => [
                'enabled' => (bool) ($user->getTwoFactorAuthentication('enabled') && $user->getTwoFactorAuthentication('secret')),
                'required' => (bool) $user->getTwoFactorAuthentication('required'),
            ],
            'passwordPolicy' => $this->policy->rules(),
        ];
    }

    /** The user as the TOTP library sees it, holding a secret that is not saved yet. */
    private function withSecret(User $user, string $secret): SecurityUser
    {
        $copy = clone $user;
        $copy->setTwoFactorAuthentication('enabled', true);
        $copy->setTwoFactorAuthentication('secret', $secret);

        return new SecurityUser($copy);
    }
}
