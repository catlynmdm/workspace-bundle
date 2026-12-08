<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard;

use Catlyn\Model\User;

/** What one widget instance asks for: class, date range (unix timestamps, null = open) and options. */
final class WidgetContext
{
    public function __construct(
        public readonly ?array $schema,
        public readonly ?int $from,
        public readonly ?int $to,
        public readonly array $options,
        public readonly User $user,
        public readonly string $locale,
        public readonly ?string $channel,
    ) {
    }

    public function classId(): ?string
    {
        return $this->schema['class']['id'] ?? null;
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    /** "col BETWEEN" condition for the range, or "1 = 1" for all time. */
    public function rangeSql(string $column): string
    {
        $parts = [];
        if ($this->from !== null) {
            $parts[] = $column . ' >= ' . $this->from;
        }
        if ($this->to !== null) {
            $parts[] = $column . ' < ' . $this->to;
        }

        return $parts ? implode(' AND ', $parts) : '1 = 1';
    }
}
