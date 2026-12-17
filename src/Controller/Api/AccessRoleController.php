<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Access\AccessState;
use Vezo\CatlynWorkspaceBundle\Access\AuditLog;
use Vezo\CatlynWorkspaceBundle\Access\RoleMeta;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/** Roles: list, create or duplicate, edit, delete. Locked roles can only be changed by admins. */
class AccessRoleController extends AbstractAccessController
{
    public function __construct(private RoleMeta $meta)
    {
    }

    #[Route('/access/roles', name: 'catlyn_workspace_api_access_roles', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->manager($request);
        $meta = $this->meta->all();
        $counts = $this->userCounts();

        $roles = [];
        foreach ($this->roles() as $role) {
            $roles[] = $this->summary($role, $meta[(int) $role->getId()] ?? null, $counts[(int) $role->getId()] ?? 0);
        }

        return $this->ok(['roles' => $roles]);
    }

    /** With copyFrom, starts from another role's rights: "Duplicate". */
    #[Route('/access/roles', name: 'catlyn_workspace_api_access_role_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $this->body($request);
        $name = trim((string) ($data['name'] ?? ''));
        if ($error = $this->nameError($name)) {
            return $this->invalid(new ValidationFailed(['name' => $error]));
        }

        $source = isset($data['copyFrom']) ? User\Role::getById((int) $data['copyFrom']) : null;
        if (isset($data['copyFrom']) && !$source) {
            throw new NotFoundHttpException('Role to copy not found.');
        }
        $payload = $source ? AccessState::read($source) : [];
        $payload = array_merge($payload, array_intersect_key($data, array_flip(['permissions', 'workspaces', 'classes', 'docTypes', 'perspectives', 'translationLanguages'])));

        $role = User\Role::create(['parentId' => 0, 'name' => $name]);
        try {
            $response = $this->apply($role, $payload + ['description' => (string) ($data['description'] ?? '')], $actor, 'create');
        } catch (\Throwable $e) {
            $role->delete();
            if ($e instanceof ValidationFailed) {
                return $this->invalid($e);
            }

            throw $e;
        }

        return $this->ok($response, Response::HTTP_CREATED);
    }

    #[Route('/access/roles/{id}', name: 'catlyn_workspace_api_access_role', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function get(int $id, Request $request): JsonResponse
    {
        $this->manager($request);

        return $this->ok(['role' => $this->detail($this->target($id))]);
    }

    #[Route('/access/roles/{id}', name: 'catlyn_workspace_api_access_role_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $role = $this->target($id);
        $this->checkLock($actor, $role);

        try {
            return $this->ok($this->apply($role, $this->body($request), $actor, 'update'));
        } catch (\Throwable $e) {
            $this->forget($role);
            if ($e instanceof ValidationFailed) {
                return $this->invalid($e);
            }

            throw $e;
        }
    }

    #[Route('/access/roles/{id}', name: 'catlyn_workspace_api_access_role_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $role = $this->target($id);
        $this->checkLock($actor, $role);
        if (in_array((int) $role->getId(), array_map('intval', $actor->getRoles()), true) && !$actor->isAdmin()) {
            throw new AccessDeniedHttpException('You cannot delete a role you have yourself.');
        }

        $this->audit->record($actor, 'delete', $role, ['state' => [AccessState::read($role), null]]);
        $role->delete();
        $this->meta->delete($id);

        return $this->ok(['ok' => true]);
    }

    /** @throws ValidationFailed */
    private function apply(User\Role $role, array $data, User $actor, string $action): array
    {
        $before = $this->auditable($role);
        $errors = [];

        if (array_key_exists('name', $data) && ($name = trim((string) $data['name'])) !== $role->getName()) {
            if ($error = $this->nameError($name)) {
                $errors['name'] = $error;
            } else {
                $role->setName($name);
            }
        }
        $current = $this->meta->get((int) $role->getId());
        $description = array_key_exists('description', $data) ? trim((string) $data['description']) : $current['description'];
        $locked = $current['locked'];
        if (array_key_exists('locked', $data) && (bool) $data['locked'] !== $locked) {
            if (!$actor->isAdmin()) {
                throw new AccessDeniedHttpException('Only administrators can lock or unlock roles.');
            }
            $locked = (bool) $data['locked'];
        }

        $after = [];
        try {
            $after = AccessState::write($role, $data, $this->known(), $this->i18n);
        } catch (ValidationFailed $e) {
            $errors += $e->errors;
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $this->rules->checkGrant($actor, $role, $before, $after);
        $role->save();
        $this->remember($role);
        $this->meta->save((int) $role->getId(), $description, $locked);

        $changes = AuditLog::diff($before, $this->auditable($role));
        if ($changes || $action === 'create') {
            $this->audit->record($actor, $action, $role, $changes);
        }

        return ['role' => $this->detail($role)];
    }

    private function auditable(User\Role $role): array
    {
        $meta = $this->meta->get((int) $role->getId());

        return AccessState::read($role) + ['name' => (string) $role->getName(), 'description' => $meta['description'], 'locked' => $meta['locked']];
    }

    private function checkLock(User $actor, User\Role $role): void
    {
        if ($this->meta->get((int) $role->getId())['locked'] && !$actor->isAdmin()) {
            throw new AccessDeniedHttpException('This role is locked. Only administrators can change it.');
        }
    }

    private function nameError(string $name): ?string
    {
        // The same rule as AbstractUser::save(), which would otherwise throw.
        if (!preg_match('/^[A-Za-z0-9._~@-]{1,50}$/', $name)) {
            return 'Use 1 to 50 letters, digits, dots, dashes, underscores, ~ or @, without spaces.';
        }
        if ($this->nameTaken($name)) {
            return 'A role with this name exists.';
        }

        return null;
    }

    private function target(int $id): User\Role
    {
        $role = User\Role::getById($id);
        if (!$role instanceof User\Role || $role->getType() !== 'role') {
            throw new NotFoundHttpException('Role not found.');
        }

        return $role;
    }

    /** @return list<User\Role> */
    private function roles(): array
    {
        $list = new User\Role\Listing();
        $list->setCondition('`type` = ?', ['role']);
        $list->setOrderKey('name');
        $list->setOrder('ASC');

        return array_values($list->getRoles());
    }

    /** @return array<int, int> role id => number of users */
    private function userCounts(): array
    {
        $counts = [];
        $list = new User\Listing();
        $list->setCondition('`type` = ? AND id > 0', ['user']);
        foreach ($list->load() as $user) {
            foreach ($user->getRoles() as $id) {
                $counts[(int) $id] = ($counts[(int) $id] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private function summary(User\Role $role, ?array $meta, int $users): array
    {
        return [
            'id' => (int) $role->getId(),
            'name' => (string) $role->getName(),
            'description' => $meta['description'] ?? '',
            'locked' => $meta['locked'] ?? false,
            'users' => $users,
            'permissions' => count($role->getPermissions()),
        ];
    }

    private function detail(User\Role $role): array
    {
        $id = (int) $role->getId();

        return $this->summary($role, $this->meta->get($id), $this->userCounts()[$id] ?? 0) + ['state' => AccessState::read($role)];
    }
}
