<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Schema;

/** Finds a field in a class schema by its path name, e.g. "specs.Battery.capacity" inside a brick. */
final class SchemaPath
{
    public static function find(array $schema, string $path): ?array
    {
        $parts = explode('.', $path);
        $field = $schema['fields'][array_shift($parts)] ?? null;
        while ($field && $parts) {
            $config = $field['config'] ?? [];
            if (isset($config['types'])) {
                $type = array_shift($parts);
                $match = array_values(array_filter($config['types'], static fn ($t) => $t['type'] === $type))[0] ?? null;
                $field = $match && $parts ? ($match['fields'][array_shift($parts)] ?? null) : null;
            } elseif (isset($config['fields'])) {
                $field = $config['fields'][array_shift($parts)] ?? null;
            } else {
                return null;
            }
        }

        return $parts ? null : $field;
    }
}
