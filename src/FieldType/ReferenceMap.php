<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

/**
 * Display data for assets and objects referenced on one grid page, loaded in bulk.
 */
final class ReferenceMap
{
    /** @param array<int, array> $assets @param array<int, array> $objects */
    public function __construct(
        private array $assets = [],
        private array $objects = [],
    ) {
    }

    public function asset(int $id): ?array
    {
        return $this->assets[$id] ?? null;
    }

    public function object(int $id): ?array
    {
        return $this->objects[$id] ?? null;
    }
}
