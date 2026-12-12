<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Catlyn\Security\User\User as SecurityUser;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Environment;
use Vezo\CatlynWorkspaceBundle\Apps\AppManager;

/**
 * The classic admin at /admin is only for admins and users or roles with
 * catlyn_classic_admin_access. Everyone else gets a 403 page that points to the workspace.
 */
class AdminAccessSubscriber implements EventSubscriberInterface
{
    // signing in and out of the admin must keep working, or users get stuck half logged in
    private const OPEN_ROUTES = '/^(catlyn_admin_(login|logout|2fa)|catlyn_settings_display_custom_logo$)/';

    public function __construct(
        private TokenStorageInterface $tokens,
        private AppManager $apps,
        private Environment $twig,
        private string $routePrefix,
        private string $appTitle = '',
        private array $theme = [],
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 7]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!$event->isMainRequest() || ($path !== '/admin' && !str_starts_with($path, '/admin/'))) {
            return;
        }
        if (preg_match(self::OPEN_ROUTES, (string) $request->attributes->get('_route'))) {
            return;
        }
        // a marketplace app under /admin is not the classic admin: its own permissions decide
        $controller = $request->attributes->get('_controller');
        if (is_string($controller) && $this->apps->ownerOf(explode('::', $controller)[0])) {
            return;
        }
        $token = $this->tokens->getToken();
        $user = $token?->getUser();
        if ($token instanceof TwoFactorTokenInterface || !$user instanceof SecurityUser) {
            return;
        }
        $catlynUser = $user->getUser();
        if ($catlynUser->isAdmin() || $catlynUser->isAllowed(Permissions::CLASSIC_ADMIN)) {
            return;
        }

        if (TwoFactorHandlers::wantsJson($request)) {
            $event->setResponse(new JsonResponse(['success' => false, 'message' => 'No access to the classic admin.'], Response::HTTP_FORBIDDEN));

            return;
        }
        $event->setResponse(new Response($this->twig->render('@CatlynWorkspace/admin_denied.html.twig', [
            'workspaceUrl' => ($this->routePrefix ?: '') . '/',
            'title' => $this->appTitle,
            'theme' => $this->theme,
            'language' => $catlynUser->getLanguage() ?: 'en',
        ]), Response::HTTP_FORBIDDEN));
    }
}
