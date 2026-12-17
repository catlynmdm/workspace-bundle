<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Apps\AppCatalog;
use Vezo\CatlynWorkspaceBundle\Apps\AppManager;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/** The app marketplace: list the apps, switch them on and off, install and uninstall their bundles. */
class AppController extends AbstractApiController
{
    public function __construct(private AppManager $apps)
    {
    }

    #[Route('/apps', name: 'catlyn_workspace_api_apps', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->manager($request);

        $language = $this->i18n->locale();

        return $this->ok(['apps' => array_map(static fn (array $a) => AppCatalog::localize($a, $language), $this->apps->all()), 'canInstall' => $user->isAdmin(), 'contactUrl' => $this->apps->contactUrl()]);
    }

    /** What the page that opens an app needs; for everyone who may use the app. */
    #[Route('/apps/{id}/about', name: 'catlyn_workspace_api_app_about', methods: ['GET'], requirements: ['id' => '[a-z0-9][a-z0-9_-]*'])]
    public function about(string $id, Request $request): JsonResponse
    {
        $user = $this->account($request);
        $app = AppCatalog::localize($this->app($id), $this->i18n->locale());
        if ($app['permission'] !== null && !$user->isAllowed($app['permission'])) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => $app['permission']]));
        }
        $href = $app['href'];
        $local = $href !== null && str_starts_with($href, '/') && !str_starts_with($href, '//');

        return $this->ok([
            'id' => $app['id'],
            'name' => $app['name'],
            'vendor' => $app['vendor'],
            'description' => $app['description'],
            'tags' => $app['tags'],
            'worksWith' => $app['worksWith'] ?? [],
            'icon' => $app['icon'],
            'color' => $app['color'],
            'restricted' => $app['restricted'],
            'enabled' => $app['enabled'],
            // shown inside the workspace layout; only pages of this site
            'frame' => $app['enabled'] && $local ? $href : null,
            'contactUrl' => $this->apps->contactUrl(),
            'canManage' => $user->isAllowed(Permissions::MANAGE_SETTINGS),
        ]);
    }

    #[Route('/apps/{id}', name: 'catlyn_workspace_api_app_switch', methods: ['PUT'], requirements: ['id' => '[a-z0-9][a-z0-9_-]*'])]
    public function switch(string $id, Request $request): JsonResponse
    {
        $user = $this->manager($request);
        $app = $this->changeable($id);
        $enabled = $this->body($request)['enabled'] ?? null;
        if (!is_bool($enabled)) {
            throw new BadRequestHttpException('"enabled" must be true or false.');
        }
        if ($app['status'] !== AppManager::INSTALLED) {
            throw new ConflictHttpException('Install the app first.');
        }
        $this->apps->setEnabled($id, $enabled, $user);

        return $this->ok(['app' => $this->apps->get($id)]);
    }

    #[Route('/apps/{id}/install', name: 'catlyn_workspace_api_app_install', methods: ['POST'], requirements: ['id' => '[a-z0-9][a-z0-9_-]*'])]
    public function install(string $id, Request $request): JsonResponse
    {
        $user = $this->admin($request);
        if (!$this->changeable($id)['canInstall']) {
            throw new ConflictHttpException('This app cannot be installed from here.');
        }
        $this->run(fn () => $this->apps->install($id));
        $this->apps->setEnabled($id, true, $user);

        return $this->ok(['app' => $this->apps->get($id)]);
    }

    #[Route('/apps/{id}/uninstall', name: 'catlyn_workspace_api_app_uninstall', methods: ['POST'], requirements: ['id' => '[a-z0-9][a-z0-9_-]*'])]
    public function uninstall(string $id, Request $request): JsonResponse
    {
        $this->admin($request);
        $app = $this->changeable($id);
        if (!$app['canUninstall']) {
            throw new ConflictHttpException('This app cannot be uninstalled from here.');
        }
        // uninstalling drops the app's tables: the caller has to repeat the app's id
        if (($this->body($request)['confirm'] ?? null) !== $id) {
            throw new BadRequestHttpException('Confirm with the id of the app.');
        }
        $this->run(fn () => $this->apps->uninstall($id));

        return $this->ok(['app' => $this->apps->get($id)]);
    }

    private function manager(Request $request): User
    {
        $user = $this->account($request);
        if (!$user->isAllowed(Permissions::MANAGE_SETTINGS)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => Permissions::MANAGE_SETTINGS]));
        }

        return $user;
    }

    /** Installers create and drop tables: administrators only. */
    private function admin(Request $request): User
    {
        $user = $this->manager($request);
        if (!$user->isAdmin()) {
            throw new AccessDeniedHttpException('Only administrators install and uninstall apps.');
        }

        return $user;
    }

    private function app(string $id): array
    {
        return $this->apps->get($id) ?? throw new NotFoundHttpException($this->i18n->trans('Unknown app "%app%".', ['%app%' => $id]));
    }

    /** An app this demo only shows cannot be switched, installed or removed from the page. */
    private function changeable(string $id): array
    {
        $app = $this->app($id);
        if ($app['restricted']) {
            throw new ConflictHttpException('This app is not switched on in this demo.');
        }

        return $app;
    }

    private function run(callable $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }
    }
}
