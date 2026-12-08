<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Access;

use Catlyn\Model\User;
use Doctrine\DBAL\Connection;

/** Who changed which user or role, when, and what changed. */
final class AuditLog
{
    public function __construct(private Connection $db)
    {
    }

    public function record(User $actor, string $action, User\UserRole $target, array $changes = []): void
    {
        $this->db->insert('catlyn_workspace_audit', [
            'created' => time(),
            'user_id' => (int) $actor->getId(),
            'user_name' => (string) $actor->getName(),
            'action' => $action,
            'target_type' => $target instanceof User ? 'user' : 'role',
            'target_id' => (int) $target->getId(),
            'target_name' => (string) $target->getName(),
            'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /** Only the keys whose value differs, as [key => [before, after]]. */
    public static function diff(array $before, array $after): array
    {
        $out = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $out[$key] = [$before[$key] ?? null, $after[$key] ?? null];
            }
        }

        return $out;
    }

    public function list(?string $targetType = null, ?int $targetId = null, int $limit = 100): array
    {
        $qb = $this->db->createQueryBuilder()
            ->select('*')->from('catlyn_workspace_audit')
            ->orderBy('id', 'DESC')->setMaxResults(min(500, max(1, $limit)));
        if ($targetType !== null) {
            $qb->andWhere('target_type = :type')->setParameter('type', $targetType);
        }
        if ($targetId !== null) {
            $qb->andWhere('target_id = :id')->setParameter('id', $targetId);
        }

        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'date' => date(DATE_ATOM, (int) $row['created']),
            'user' => ['id' => (int) $row['user_id'], 'name' => $row['user_name']],
            'action' => $row['action'],
            'target' => ['type' => $row['target_type'], 'id' => (int) $row['target_id'], 'name' => $row['target_name']],
            'changes' => json_decode($row['changes'], true) ?: [],
        ], $qb->executeQuery()->fetchAllAssociative());
    }
}
