<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Cache\RuntimeCache;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Catlyn\Db;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;
use Vezo\CatlynWorkspaceBundle\Access\AccessRules;
use Vezo\CatlynWorkspaceBundle\Access\AuditLog;
use Vezo\CatlynWorkspaceBundle\Access\PermissionCatalogue;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/** Shared parts of the user and role management API. All of it needs the "users" permission. */
abstract class AbstractAccessController extends AbstractApiController
{
    protected AccessRules $rules;

    protected AuditLog $audit;

    protected PermissionCatalogue $catalogue;

    #[Required]
    public function setAccessDependencies(AccessRules $rules, AuditLog $audit, PermissionCatalogue $catalogue): void
    {
        $this->rules = $rules;
        $this->audit = $audit;
        $this->catalogue = $catalogue;
    }

    protected function manager(Request $request): User
    {
        $actor = $this->account($request);
        $this->rules->requireManager($actor);

        return $actor;
    }

    /** What a payload may refer to, for validation. */
    protected function known(): array
    {
        // plain queries: listings would put half-saved roles into the runtime cache
        return [
            'permissions' => $this->catalogue->keys(),
            'classes' => array_map(static fn (ClassDefinition $c) => (string) $c->getId(), (new ClassDefinition\Listing())->load()),
            'roles' => array_map('intval', Db::get()->fetchFirstColumn("SELECT id FROM users WHERE `type` = 'role'")),
        ];
    }

    /** A refused change leaves the cached user or role modified: drop it so later reads go to the database. */
    protected function forget(User\UserRole $target): void
    {
        $cache = RuntimeCache::getInstance();
        if ($cache->offsetExists('user_' . $target->getId())) {
            $cache->offsetUnset('user_' . $target->getId());
        }
    }

    /** Later reads in this request see what was saved, not an older copy. */
    protected function remember(User\UserRole $target): void
    {
        RuntimeCache::set('user_' . $target->getId(), $target);
    }

    protected function nameTaken(string $name): bool
    {
        return (bool) Db::get()->fetchOne('SELECT 1 FROM users WHERE name = ?', [$name]);
    }

    protected function invalid(ValidationFailed $e): JsonResponse
    {
        return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
