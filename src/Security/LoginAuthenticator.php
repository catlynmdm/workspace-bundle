<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;

/**
 * JSON sign-in for the workspace. Errors stay generic so the form can't be used to
 * find out which user names exist.
 */
class LoginAuthenticator extends AbstractAuthenticator
{
    public const ROUTE = 'catlyn_workspace_login_check';
    public const CSRF_ID = 'catlyn_workspace_login';

    public function __construct(private LoginTarget $target)
    {
    }

    public function supports(Request $request): ?bool
    {
        return $request->isMethod('POST') && $request->attributes->get('_route') === self::ROUTE;
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $data = $request->toArray();
        } catch (\Throwable) {
            $data = [];
        }
        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        if ($username === '' || $password === '' || strlen($username) > 190) {
            throw new CustomUserMessageAuthenticationException('invalid_credentials');
        }

        $remember = new RememberMeBadge();
        if (!empty($data['remember'])) {
            $remember->enable();
        }

        return new Passport(
            new UserBadge($username),
            new CustomCredentials(static function (mixed $password, UserInterface $user): bool {
                if (!$user instanceof SecurityUser || !Authentication::verifyPassword($user->getUser(), (string) $password)) {
                    return false;
                }
                // the password was right, so saying why is fine here
                if (!$user->getUser()->isAllowed(Permissions::ACCESS)) {
                    throw new CustomUserMessageAuthenticationException('no_access');
                }

                return true;
            }, $password),
            [new CsrfTokenBadge(self::CSRF_ID, (string) $request->headers->get('X-Catlyn-Csrf-Token', $data['csrfToken'] ?? '')), $remember]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        if ($token instanceof TwoFactorTokenInterface) {
            return new JsonResponse(['twoFactor' => true]);
        }
        $user = $token->getUser();
        $requested = $request->toArray()['redirect'] ?? null;

        return new JsonResponse([
            'redirect' => $user instanceof SecurityUser ? $this->target->resolve($user->getUser(), is_string($requested) ? $requested : null) : null,
        ]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $error = match (true) {
            $exception instanceof TooManyLoginAttemptsAuthenticationException => 'too_many_attempts',
            $exception instanceof InvalidCsrfTokenException => 'csrf',
            $exception instanceof CustomUserMessageAuthenticationException && $exception->getMessageKey() === 'no_access' => 'no_access',
            default => 'invalid_credentials',
        };
        if ($error === 'invalid_credentials') {
            // keep the timing of unknown users close to that of wrong passwords
            usleep(random_int(100_000, 250_000));
        }

        return new JsonResponse(['error' => $error], match ($error) {
            'too_many_attempts' => Response::HTTP_TOO_MANY_REQUESTS,
            'no_access' => Response::HTTP_FORBIDDEN,
            default => Response::HTTP_UNAUTHORIZED,
        });
    }
}
