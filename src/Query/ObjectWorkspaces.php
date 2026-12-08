<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Catlyn\Model\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Objects (alias o) the user may view, the way Catlyn decides it for one object: the workspace
 * entry with the longest path above the object wins, the user's own before its roles'.
 */
final class ObjectWorkspaces
{
    /** Null when the user sees everything. */
    public static function condition(User $user, QueryBuilder $qb): ?string
    {
        if ($user->isAdmin()) {
            return null;
        }
        $ids = $qb->createNamedParameter(array_map('intval', [$user->getId(), ...$user->getRoles()]), ArrayParameterType::INTEGER);
        $own = $qb->createNamedParameter($user->getId(), ParameterType::INTEGER);
        $full = 'CONCAT(o.path, o.`key`)';

        return "COALESCE((SELECT ws.`view` FROM users_workspaces_object ws WHERE ws.userId IN ($ids)"
            . " AND (ws.cpath = '/' OR ws.cpath = $full OR LEFT($full, CHAR_LENGTH(ws.cpath) + 1) = CONCAT(ws.cpath, '/'))"
            . " ORDER BY CHAR_LENGTH(ws.cpath) DESC, ws.userId = $own DESC, ws.`view` DESC LIMIT 1), 0) = 1";
    }
}
