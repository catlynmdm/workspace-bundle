<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Catlyn\Model\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Objects (alias o) the user may view, the way Catlyn decides it for one object: the workspace
 * entry with the longest path above the object wins, the user's own before its roles'.
 */
final class ObjectWorkspaces
{
    /** Null when the user sees everything. */
    public static function condition(User $user, QueryBuilder $qb, Connection $db): ?string
    {
        if ($user->isAdmin()) {
            return null;
        }
        $own = (int) $user->getId();
        $rows = $db->fetchAllAssociative(
            'SELECT cpath, `view`, userId FROM users_workspaces_object WHERE userId IN (?)',
            [array_map('intval', [$own, ...$user->getRoles()])],
            [ArrayParameterType::INTEGER]
        );
        usort($rows, static fn (array $a, array $b) => [mb_strlen($b['cpath']), (int) $b['userId'] === $own, (int) $b['view']]
            <=> [mb_strlen($a['cpath']), (int) $a['userId'] === $own, (int) $a['view']]);

        // the entries are few, so they go into the query as one CASE instead of a lookup per row
        $full = 'CONCAT(o.path, o.`key`)';
        $cases = [];
        $seen = [];
        foreach ($rows as $row) {
            $path = (string) $row['cpath'];
            if (isset($seen[$path])) {
                continue;
            }
            $seen[$path] = true;
            $view = (int) $row['view'] === 1 ? 1 : 0;
            if ($path === '/') {
                if (!$cases) {
                    return $view ? null : '1 = 0';
                }
                $cases[] = "ELSE $view";
                break;
            }
            $exact = $qb->createNamedParameter($path);
            $below = $qb->createNamedParameter($path . '/');
            $cases[] = "WHEN $full = $exact OR LEFT($full, " . (mb_strlen($path) + 1) . ") = $below THEN $view";
        }
        if (!$cases) {
            return '1 = 0';
        }
        if (!str_starts_with((string) end($cases), 'ELSE')) {
            $cases[] = 'ELSE 0';
        }

        return 'CASE ' . implode(' ', $cases) . ' END = 1';
    }
}
