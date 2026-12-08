<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\View\ViewRepository;
use Vezo\CatlynWorkspaceBundle\View\ViewState;

/**
 * Saved views: private by default, shareable with roles, and one per class can be
 * published as the class default.
 */
class ViewController extends AbstractApiController
{
    public function __construct(private ViewRepository $views)
    {
    }

    #[Route('/classes/{class}/views', name: 'catlyn_workspace_api_views', methods: ['GET'])]
    public function list(string $class, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $classId = $this->schemaFor($class)['class']['id'];

        $visible = array_values(array_filter(
            $this->views->findByClass($classId),
            fn (array $view) => $this->canSee($view, $user)
        ));
        $owners = $this->ownerNames(array_column($visible, 'userId'));

        $userDefault = $this->views->getUserDefault($user->getId(), $classId);
        $ids = array_column($visible, 'id');
        $classDefault = array_values(array_filter($visible, static fn ($v) => $v['classDefault']))[0]['id'] ?? null;

        return $this->ok([
            'views' => array_map(fn ($v) => $this->present($v, $user, $owners), $visible),
            'userDefault' => in_array($userDefault, $ids, true) ? $userDefault : null,
            'defaultViewId' => in_array($userDefault, $ids, true) ? $userDefault : $classDefault,
        ]);
    }

    #[Route('/classes/{class}/views', name: 'catlyn_workspace_api_views_create', methods: ['POST'])]
    public function create(string $class, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $classId = $this->schemaFor($class)['class']['id'];
        $data = $this->body($request);

        $roles = $this->rolesFrom($data, $user, []);
        $classDefault = $this->classDefaultFrom($data, $user, false);
        $id = $this->views->insert($classId, $user->getId(), $this->name($data), ViewState::clean($data['state'] ?? []), $roles, $classDefault);

        return $this->ok(['view' => $this->present($this->views->find($id), $user, $this->ownerNames([$user->getId()]))], 201);
    }

    #[Route('/views/{id}', name: 'catlyn_workspace_api_views_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $view = $this->editable($id, $user);
        $data = $this->body($request);

        if (array_key_exists('name', $data)) {
            $view['name'] = $this->name($data);
        }
        if (array_key_exists('state', $data)) {
            $view['state'] = ViewState::clean($data['state']);
        }
        $view['sharedRoles'] = $this->rolesFrom($data, $user, $view['sharedRoles']);
        $view['classDefault'] = $this->classDefaultFrom($data, $user, $view['classDefault']);
        $this->views->update($view);

        return $this->ok(['view' => $this->present($this->views->find($id), $user, $this->ownerNames([$view['userId']]))]);
    }

    #[Route('/views/{id}', name: 'catlyn_workspace_api_views_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $this->editable($id, $user);
        $this->views->delete($id);

        return $this->ok(['deleted' => $id]);
    }

    #[Route('/classes/{class}/views/default', name: 'catlyn_workspace_api_views_default', methods: ['PUT'])]
    public function setDefault(string $class, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $classId = $this->schemaFor($class)['class']['id'];
        $viewId = $this->body($request)['viewId'] ?? null;

        if ($viewId !== null) {
            $view = $this->views->find((int) $viewId);
            if (!$view || $view['classId'] !== $classId || !$this->canSee($view, $user)) {
                throw new NotFoundHttpException('View not found.');
            }
        }
        $this->views->setUserDefault($user->getId(), $classId, $viewId === null ? null : (int) $viewId);

        return $this->ok(['userDefault' => $viewId === null ? null : (int) $viewId]);
    }

    private function canSee(array $view, User $user): bool
    {
        return $view['userId'] === $user->getId()
            || $view['classDefault']
            || array_intersect($view['sharedRoles'], array_map('intval', $user->getRoles()));
    }

    private function canEdit(array $view, User $user): bool
    {
        return $view['userId'] === $user->getId()
            || $user->isAdmin()
            || ($view['classDefault'] && $user->isAllowed(Permissions::CONFIGURE));
    }

    private function editable(int $id, User $user): array
    {
        $view = $this->views->find($id);
        if (!$view || !$this->canSee($view, $user)) {
            throw new NotFoundHttpException('View not found.');
        }
        if (!$this->canEdit($view, $user)) {
            throw new AccessDeniedHttpException('You cannot change this view.');
        }

        return $view;
    }

    private function rolesFrom(array $data, User $user, array $current): array
    {
        if (!array_key_exists('sharedRoles', $data)) {
            return $current;
        }
        $roles = array_values(array_unique(array_map('intval', (array) $data['sharedRoles'])));
        if ($roles !== $current && !$user->isAllowed(Permissions::SHARED_VIEWS)) {
            throw new AccessDeniedHttpException('Missing permission to share views.');
        }

        return $roles;
    }

    private function classDefaultFrom(array $data, User $user, bool $current): bool
    {
        if (!array_key_exists('classDefault', $data)) {
            return $current;
        }
        $value = (bool) $data['classDefault'];
        if ($value !== $current && !$user->isAllowed(Permissions::CONFIGURE)) {
            throw new AccessDeniedHttpException('Missing permission to publish class default views.');
        }

        return $value;
    }

    private function name(array $data): string
    {
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 190);
        if ($name === '') {
            throw new BadRequestHttpException('A view needs a name.');
        }

        return $name;
    }

    private function present(array $view, User $user, array $owners): array
    {
        return [
            'id' => $view['id'],
            'name' => $view['name'],
            'state' => $view['state'],
            'owner' => ['id' => $view['userId'], 'name' => $owners[$view['userId']] ?? ('#' . $view['userId'])],
            'mine' => $view['userId'] === $user->getId(),
            'sharedRoles' => $view['sharedRoles'],
            'classDefault' => $view['classDefault'],
            'canEdit' => $this->canEdit($view, $user),
            'modificationDate' => $view['modificationDate'],
        ];
    }

    /** @return array<int, string> */
    private function ownerNames(array $ids): array
    {
        $out = [];
        foreach (array_unique($ids) as $id) {
            $owner = User::getById($id);
            if ($owner instanceof User) {
                $out[$id] = trim($owner->getFirstname() . ' ' . $owner->getLastname()) ?: $owner->getName();
            }
        }

        return $out;
    }
}
