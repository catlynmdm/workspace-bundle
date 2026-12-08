<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/**
 * Signs the user out of the workspace after catlyn_workspace.session_timeout idle minutes.
 * Remember-me logins are left alone: the user asked to stay signed in.
 */
class IdleTimeoutSubscriber implements EventSubscriberInterface
{
    public const FIREWALL = 'catlyn_workspace';
    private const LAST_SEEN = '_catlyn_workspace_seen';

    public function __construct(
        private TokenStorageInterface $tokens,
        private Security $security,
        private int $sessionTimeout,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // after the firewall (8) has loaded the token
        return [KernelEvents::REQUEST => ['onRequest', 7]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $this->sessionTimeout <= 0 || !$request->hasSession()
            || $this->security->getFirewallConfig($request)?->getName() !== self::FIREWALL) {
            return;
        }
        $token = $this->tokens->getToken();
        if (!$token instanceof PostAuthenticationToken && !$token instanceof TwoFactorTokenInterface) {
            return;
        }

        $session = $request->getSession();
        $now = time();
        $seen = (int) $session->get(self::LAST_SEEN, $now);
        if ($now - $seen > $this->sessionTimeout * 60) {
            $this->tokens->setToken(null);
            $session->remove('_security_' . self::FIREWALL);
            $session->remove(self::LAST_SEEN);

            return;
        }
        $session->set(self::LAST_SEEN, $now);
    }
}
