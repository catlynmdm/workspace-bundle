<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Catlyn\Security\User\User as SecurityUser;
use Scheb\TwoFactorBundle\Security\Http\Authentication\AuthenticationRequiredHandlerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

/** JSON answers for the second sign-in step, which the login page posts to. */
class TwoFactorHandlers implements AuthenticationRequiredHandlerInterface, AuthenticationSuccessHandlerInterface, AuthenticationFailureHandlerInterface
{
    public const MAX_ATTEMPTS = 5;
    private const ATTEMPTS = '_catlyn_workspace_2fa_attempts';

    public function __construct(
        private UrlGeneratorInterface $urls,
        private TokenStorageInterface $tokens,
        private LoginTarget $target,
    ) {
    }

    public function onAuthenticationRequired(Request $request, TokenInterface $token): Response
    {
        if (self::wantsJson($request)) {
            return new JsonResponse(['error' => 'two_factor_required'], Response::HTTP_UNAUTHORIZED);
        }

        return new RedirectResponse($this->urls->generate('catlyn_workspace_2fa'));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $request->getSession()->remove(self::ATTEMPTS);
        $user = $token->getUser();
        $requested = $request->request->get('redirect');

        return new JsonResponse([
            'redirect' => $user instanceof SecurityUser ? $this->target->resolve($user->getUser(), is_string($requested) ? $requested : null) : null,
        ]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $session = $request->getSession();
        $attempts = (int) $session->get(self::ATTEMPTS, 0) + 1;
        if ($attempts >= self::MAX_ATTEMPTS) {
            // too many wrong codes: start over with the password, which is throttled
            $session->remove(self::ATTEMPTS);
            $this->tokens->setToken(null);

            return new JsonResponse(['error' => 'too_many_attempts'], Response::HTTP_TOO_MANY_REQUESTS);
        }
        $session->set(self::ATTEMPTS, $attempts);

        return new JsonResponse(['error' => 'invalid_code'], Response::HTTP_UNAUTHORIZED);
    }

    public static function wantsJson(Request $request): bool
    {
        return $request->isXmlHttpRequest() || str_contains((string) $request->headers->get('Accept'), 'application/json');
    }
}
