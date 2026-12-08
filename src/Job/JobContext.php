<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job;

use Catlyn\Model\User;

/** What a job type works with: its payload, the user it runs as, and progress reporting. */
final class JobContext
{
    private int $processed = 0;
    private int $failed = 0;
    private array $errors = [];
    private int $lastFlush = 0;
    private array $result = [];

    public function __construct(
        public readonly array $job,
        public readonly User $user,
        public readonly array $schema,
        private JobRepository $jobs,
    ) {
    }

    public function options(): array
    {
        return $this->job['payload']['options'] ?? [];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->job['payload']['ids'] ?? [];
    }

    public function ok(): void
    {
        ++$this->processed;
        $this->flush();
    }

    public function fail(int $objectId, string $message): void
    {
        ++$this->processed;
        ++$this->failed;
        $this->errors[] = ['id' => $objectId, 'message' => $message];
        $this->flush();
    }

    public function cancelled(): bool
    {
        return $this->jobs->status($this->job['id']) === JobRepository::CANCELLED;
    }

    public function flush(bool $force = false): void
    {
        // a write per object would slow big jobs down; once a second is enough for the UI
        if ($force || time() !== $this->lastFlush) {
            $this->jobs->progress($this->job['id'], $this->processed, $this->failed, $this->errors);
            $this->lastFlush = time();
        }
    }

    /** Extra result data, e.g. the export file name. */
    public function setResult(array $result): void
    {
        $this->result = $result;
    }

    public function result(): array
    {
        return $this->result;
    }

    public function failedCount(): int
    {
        return $this->failed;
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
