<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job;

use Doctrine\DBAL\Connection;

class JobRepository
{
    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    private const TABLE = 'catlyn_workspace_job';
    /** Errors kept per job; the count goes on. */
    private const MAX_ERRORS = 100;

    public function __construct(private Connection $db)
    {
    }

    public function create(string $type, int $userId, ?string $classId, string $label, int $total, array $payload): int
    {
        $this->db->insert(self::TABLE, [
            'type' => $type,
            'user_id' => $userId,
            'class_id' => $classId,
            'label' => mb_substr($label, 0, 255),
            'status' => self::QUEUED,
            'total' => $total,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'result' => json_encode(['errors' => []]),
            'created' => time(),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);

        return $row ? $this->hydrate($row) : null;
    }

    /** @return list<array> */
    public function recent(int $userId, int $limit = 20): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE user_id = ? ORDER BY id DESC LIMIT ' . $limit,
            [$userId]
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function start(int $id): void
    {
        $this->db->update(self::TABLE, ['status' => self::RUNNING], ['id' => $id, 'status' => self::QUEUED]);
    }

    public function progress(int $id, int $processed, int $failed, array $errors): void
    {
        $this->db->update(self::TABLE, [
            'processed' => $processed,
            'failed' => $failed,
            'result' => json_encode(['errors' => array_slice($errors, 0, self::MAX_ERRORS)]),
        ], ['id' => $id]);
    }

    public function finish(int $id, string $status, array $result): void
    {
        $this->db->update(self::TABLE, [
            'status' => $status,
            'result' => json_encode($result),
            'finished' => time(),
        ], ['id' => $id]);
    }

    /** Only queued or running jobs can be cancelled; the runner checks between batches. */
    public function cancel(int $id): bool
    {
        return (bool) $this->db->executeStatement(
            'UPDATE ' . self::TABLE . ' SET status = ?, finished = ? WHERE id = ? AND status IN (?, ?)',
            [self::CANCELLED, time(), $id, self::QUEUED, self::RUNNING]
        );
    }

    public function status(int $id): ?string
    {
        $status = $this->db->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = ?', [$id]);

        return $status === false ? null : $status;
    }

    private function hydrate(array $row): array
    {
        $result = json_decode((string) $row['result'], true) ?: [];

        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'userId' => (int) $row['user_id'],
            'classId' => $row['class_id'],
            'label' => $row['label'],
            'status' => $row['status'],
            'total' => (int) $row['total'],
            'processed' => (int) $row['processed'],
            'failed' => (int) $row['failed'],
            'payload' => json_decode($row['payload'], true) ?: [],
            'errors' => $result['errors'] ?? [],
            'file' => $result['file'] ?? null,
            'message' => $result['message'] ?? null,
            'asset' => $result['asset'] ?? null,
            'created' => (int) $row['created'],
            'finished' => $row['finished'] !== null ? (int) $row['finished'] : null,
        ];
    }
}
