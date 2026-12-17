<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\Settings\WorkspaceSettings;

/** Workspace settings an admin changes at runtime; the bundle config gives the defaults. */
class SettingsController extends AbstractApiController
{
    public function __construct(
        private WorkspaceSettings $settings,
        #[Autowire('%catlyn_workspace.route_prefix%')] private string $basePath,
    ) {
    }

    #[Route('/settings', name: 'catlyn_workspace_api_settings', methods: ['GET'])]
    public function show(Request $request): JsonResponse
    {
        $this->manager($request);

        return $this->ok($this->state());
    }

    #[Route('/settings', name: 'catlyn_workspace_api_settings_save', methods: ['PUT'])]
    public function save(Request $request): JsonResponse
    {
        $this->manager($request);
        $values = $this->body($request)['values'] ?? null;
        try {
            $this->settings->save(is_array($values) ? $values : []);
        } catch (ValidationFailed $e) {
            return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->ok($this->state());
    }

    #[Route('/settings', name: 'catlyn_workspace_api_settings_reset', methods: ['DELETE'])]
    public function reset(Request $request): JsonResponse
    {
        $this->manager($request);
        $keys = $this->body($request)['keys'] ?? null;
        $this->settings->reset(is_array($keys) ? array_map('strval', $keys) : null);

        return $this->ok($this->state());
    }

    private function state(): array
    {
        return [
            'values' => $this->settings->all(),
            'defaults' => $this->settings->defaults(),
            'changed' => array_keys($this->settings->overrides()),
            // a container parameter: changing it needs the config file and a cache rebuild
            'basePath' => $this->basePath ?: '/',
        ];
    }

    private function manager(Request $request): User
    {
        $user = $this->account($request);
        if (!$user->isAllowed(Permissions::MANAGE_SETTINGS)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => Permissions::MANAGE_SETTINGS]));
        }

        return $user;
    }
}
