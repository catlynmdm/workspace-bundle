<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Access;

use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Who may change which user or role. Same base rule as the classic admin (the "users"
 * permission, admins only for admins), plus: nobody hands out rights they don't have.
 */
final class AccessRules
{
    public const MANAGE = 'users';

    public function __construct(private UiTranslator $i18n)
    {
    }

    public function requireManager(User $actor): void
    {
        if (!$actor->isAllowed(self::MANAGE)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => self::MANAGE]));
        }
    }

    public function checkTarget(User $actor, User\UserRole $target): void
    {
        if ((int) $target->getId() === 0 || $target->getName() === 'system') {
            throw new AccessDeniedHttpException('The system user cannot be changed.');
        }
        if ($target instanceof User && $target->isAdmin() && !$actor->isAdmin()) {
            throw new AccessDeniedHttpException('Only administrators can change administrators.');
        }
    }

    public function checkDelete(User $actor, User\UserRole $target): void
    {
        $this->checkTarget($actor, $target);
        if ($target->getId() === $actor->getId()) {
            throw new AccessDeniedHttpException('You cannot delete your own account.');
        }
    }

    /**
     * Compares the state before and after a change and refuses anything the actor could
     * not do themselves. Taking rights away is always allowed.
     */
    public function checkGrant(User $actor, User\UserRole $target, array $before, array $after): void
    {
        if ($target instanceof User && $target->getId() === $actor->getId()) {
            $this->checkSelf($actor, $before, $after);
        }
        if ($actor->isAdmin()) {
            return;
        }

        if (($after['admin'] ?? false) && !($before['admin'] ?? false)) {
            throw new AccessDeniedHttpException('Only administrators can make someone an administrator.');
        }

        foreach (array_diff($after['permissions'], $before['permissions']) as $key) {
            if (!$actor->isAllowed($key)) {
                throw new AccessDeniedHttpException($this->i18n->trans('You cannot grant "%permission%": you do not have it yourself.', ['%permission%' => $key]));
            }
        }

        foreach (array_diff($after['roles'] ?? [], $before['roles'] ?? []) as $roleId) {
            $role = User\Role::getById((int) $roleId);
            if (!$role) {
                continue;
            }
            foreach ($role->getPermissions() as $key) {
                if (!$actor->isAllowed($key)) {
                    throw new AccessDeniedHttpException($this->i18n->trans('You cannot assign role "%role%": it grants "%permission%", which you do not have.', ['%role%' => (string) $role->getName(), '%permission%' => $key]));
                }
            }
        }

        $this->checkNarrowing($actor->getClasses(), $before['classes'], $after['classes'], 'You can only allow classes that you are allowed yourself.');
        $this->checkNarrowing($actor->getDocTypes(), $before['docTypes'], $after['docTypes'], 'You can only allow document types that you are allowed yourself.');

        foreach ($after['workspaces'] as $type => $rows) {
            $old = array_column($before['workspaces'][$type] ?? [], null, 'path');
            foreach ($rows as $row) {
                $element = ElementService::getElementByPath($type, $row['path']);
                foreach (AccessState::flags($type) as $flag) {
                    if (!empty($row[$flag]) && empty($old[$row['path']][$flag])
                        && (!$element || !$element->isAllowed($flag, $actor))) {
                        throw new AccessDeniedHttpException($this->i18n->trans('You cannot grant "%permission%" on %path%: you do not have it yourself.', ['%permission%' => $flag, '%path%' => $row['path']]));
                    }
                }
            }
        }
    }

    /** An empty list means "all"; someone limited to a list can only hand out part of it. */
    private function checkNarrowing(array $own, array $before, array $after, string $message): void
    {
        if (!$own || $after === $before) {
            return;
        }
        if (!$after || array_diff($after, $own)) {
            throw new AccessDeniedHttpException($message);
        }
    }

    // nobody locks themselves out by accident
    private function checkSelf(User $actor, array $before, array $after): void
    {
        if (($before['active'] ?? true) && !($after['active'] ?? true)) {
            throw new AccessDeniedHttpException('You cannot deactivate your own account.');
        }
        if (($before['admin'] ?? false) && !($after['admin'] ?? false)) {
            throw new AccessDeniedHttpException('You cannot remove your own administrator rights.');
        }
        if (!$actor->isAdmin() && in_array(self::MANAGE, $before['permissions'], true) && !in_array(self::MANAGE, $after['permissions'], true)) {
            throw new AccessDeniedHttpException('You cannot remove your own user management permission.');
        }
    }
}
