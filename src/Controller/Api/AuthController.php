<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Catlyn\Tool\Authentication;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Vezo\CatlynWorkspaceBundle\Security\LoginAuthenticator;
use Vezo\CatlynWorkspaceBundle\Security\PasswordPolicy;
use Vezo\CatlynWorkspaceBundle\Security\PasswordReset;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\Security\ResetMailer;

/** Sign-in helpers that work without a session: forgot and reset password. */
class AuthController extends AbstractApiController
{
    public function __construct(
        private CsrfTokenManagerInterface $csrfTokens,
        private PasswordPolicy $policy,
        private PasswordReset $resets,
        private ResetMailer $mailer,
    ) {
    }

    #[Route('/auth/login', name: LoginAuthenticator::ROUTE, methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('The workspace firewall handles this route.');
    }

    #[Route('/auth/forgot', name: 'catlyn_workspace_api_forgot', methods: ['POST'])]
    public function forgot(Request $request, RateLimiterFactoryInterface $resetPasswordLimiter): JsonResponse
    {
        $data = $this->publicBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        if (!$resetPasswordLimiter->create('workspace-' . $request->getClientIp())->consume()->isAccepted()) {
            return $this->ok(['error' => 'too_many_attempts'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $name = trim((string) ($data['username'] ?? ''));
        $user = $name !== '' ? User::getByName($name) : null;
        if ($user instanceof User && $user->isActive() && $user->getEmail() && $user->isAllowed(Permissions::ACCESS)) {
            $this->mailer->send($user, $request->getScheme());
        } else {
            usleep(random_int(100_000, 250_000));
        }

        // same answer whether or not the user exists
        return $this->ok(['ok' => true]);
    }

    #[Route('/auth/reset/{token}', name: 'catlyn_workspace_api_reset_check', methods: ['GET'])]
    public function check(string $token): JsonResponse
    {
        return $this->ok(['valid' => $this->resets->find($token) !== null, 'policy' => $this->policy->rules()]);
    }

    #[Route('/auth/reset', name: 'catlyn_workspace_api_reset', methods: ['POST'])]
    public function reset(Request $request): JsonResponse
    {
        $data = $this->publicBody($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $token = (string) ($data['token'] ?? '');
        $password = (string) ($data['password'] ?? '');
        $user = $this->resets->find($token);
        if (!$user) {
            return $this->ok(['error' => 'invalid_token'], Response::HTTP_BAD_REQUEST);
        }
        $violations = $this->policy->violations($password, $user->getName());
        if ($violations) {
            return $this->ok(['error' => 'policy', 'violations' => $violations], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$this->resets->reset($token, $password)) {
            return $this->ok(['error' => 'invalid_token'], Response::HTTP_BAD_REQUEST);
        }

        return $this->ok(['ok' => true]);
    }

    #[Route('/auth/password', name: 'catlyn_workspace_api_password', methods: ['POST'])]
    public function changePassword(Request $request): JsonResponse
    {
        $user = $this->account($request);
        $data = $this->body($request);
        if (!Authentication::verifyPassword($user, (string) ($data['current'] ?? ''))) {
            return $this->ok(['error' => 'wrong_password'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $password = (string) ($data['password'] ?? '');
        $violations = $this->policy->violations($password, $user->getName());
        if ($violations) {
            return $this->ok(['error' => 'policy', 'violations' => $violations], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user->setPassword(Authentication::getPasswordHash($user->getName(), $password));
        $user->save();

        return $this->ok(['ok' => true]);
    }

    /** JSON body of a call made before signing in, checked against the login form's CSRF token. */
    private function publicBody(Request $request): array|JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $token = (string) $request->headers->get('X-Catlyn-Csrf-Token', is_array($data) ? ($data['csrfToken'] ?? '') : '');
        if (!is_array($data) || !$this->csrfTokens->isTokenValid(new CsrfToken(LoginAuthenticator::CSRF_ID, $token))) {
            return $this->ok(['error' => 'csrf'], Response::HTTP_FORBIDDEN);
        }

        return $data;
    }
}
