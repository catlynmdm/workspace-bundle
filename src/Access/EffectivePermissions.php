<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Access;

use Catlyn\Model\User;

/**
 * What a user ends up with once their own rights and their roles' rights are merged,
 * and where each grant comes from. Mirrors how Catlyn decides: for folders, the deepest
 * path wins, the user's own row beats their roles', and among roles a grant wins.
 */
final class EffectivePermissions
{
    public function for(User $user): array
    {
        $own = AccessState::read($user);
        $roles = [];
        foreach ($user->getRoles() as $id) {
            if ($role = User\Role::getById((int) $id)) {
                $roles[] = ['name' => (string) $role->getName(), 'state' => AccessState::read($role)];
            }
        }

        $permissions = [];
        foreach ($own['permissions'] as $key) {
            $permissions[$key][] = 'user';
        }
        foreach ($roles as $role) {
            foreach ($role['state']['permissions'] as $key) {
                $permissions[$key][] = $role['name'];
            }
        }
        ksort($permissions);

        $workspaces = [];
        foreach (AccessState::TYPES as $type) {
            $rows = [];
            foreach ($own['workspaces'][$type] as $row) {
                $rows[$row['path']] = $row + ['source' => ['user']];
            }
            foreach ($roles as $role) {
                foreach ($role['state']['workspaces'][$type] as $row) {
                    $path = $row['path'];
                    if (isset($rows[$path]) && $rows[$path]['source'] === ['user']) {
                        continue;
                    }
                    if (!isset($rows[$path])) {
                        $rows[$path] = $row + ['source' => [$role['name']]];
                        continue;
                    }
                    foreach (AccessState::flags($type) as $flag) {
                        $rows[$path][$flag] = $rows[$path][$flag] || $row[$flag];
                    }
                    $rows[$path]['source'][] = $role['name'];
                }
            }
            ksort($rows);
            $workspaces[$type] = array_values($rows);
        }

        $merge = static function (string $key) use ($own, $roles): array {
            // an empty list means "no limit", and any unlimited source makes the result unlimited
            $lists = [$own[$key], ...array_map(static fn (array $r) => $r['state'][$key], $roles)];
            if (in_array([], $lists, true)) {
                return [];
            }
            $all = array_values(array_unique(array_merge(...$lists)));
            sort($all);

            return $all;
        };

        return [
            'admin' => $user->isAdmin(),
            'permissions' => array_map(
                static fn (string $key, array $sources) => ['key' => $key, 'source' => $sources],
                array_keys($permissions),
                $permissions
            ),
            'workspaces' => $workspaces,
            'classes' => $merge('classes'),
            'docTypes' => $merge('docTypes'),
        ];
    }
}
