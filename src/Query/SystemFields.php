<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

/**
 * The object columns every class has (id, key, path, ...), addressed as "@name".
 */
final class SystemFields
{
    public const FIELDS = [
        '@id' => ['column' => 'id', 'type' => 'system.id', 'title' => 'ID', 'widgets' => ['range'], 'search' => false],
        '@key' => ['column' => 'key', 'type' => 'system.key', 'title' => 'Key', 'widgets' => ['text'], 'search' => true],
        '@path' => ['column' => 'path', 'type' => 'system.path', 'title' => 'Path', 'widgets' => ['text'], 'search' => true],
        '@published' => ['column' => 'published', 'type' => 'system.published', 'title' => 'Published', 'widgets' => ['boolean'], 'search' => false],
        '@creationDate' => ['column' => 'creationDate', 'type' => 'system.datetime', 'title' => 'Created', 'widgets' => ['daterange'], 'search' => false],
        '@modificationDate' => ['column' => 'modificationDate', 'type' => 'system.datetime', 'title' => 'Modified', 'widgets' => ['daterange'], 'search' => false],
        '@userModification' => ['column' => 'userModification', 'type' => 'system.user', 'title' => 'Modified by', 'widgets' => ['user'], 'search' => false],
        '@owner' => ['column' => 'userOwner', 'type' => 'system.user', 'title' => 'Owner', 'widgets' => ['user'], 'search' => false],
        // place in the class's first workflow, joined as "w"; only in the schema when the class has one
        '@workflow' => ['column' => 'place', 'alias' => 'w', 'type' => 'system.workflow', 'title' => 'Status', 'widgets' => ['multiselect'], 'search' => false],
        // stored score for the requested channel and locale, joined as "c"
        '@completeness' => ['column' => 'score', 'alias' => 'c', 'type' => 'system.completeness', 'title' => 'Completeness', 'widgets' => ['range'], 'search' => false],
    ];

    public static function has(string $field): bool
    {
        return isset(self::FIELDS[$field]);
    }

    public static function column(string $field): string
    {
        return self::FIELDS[$field]['column'];
    }

    public static function alias(string $field): string
    {
        return self::FIELDS[$field]['alias'] ?? 'o';
    }

    public static function buildFilter(FilterContext $ctx, string $field, string $widget, array $filter, array $info = []): ?string
    {
        $column = self::column($field);
        $ctx = $ctx->withAlias(self::alias($field));
        if ($field === '@workflow') {
            return self::workflowFilter($ctx, $filter, $info['config']['initial'] ?? []);
        }

        return match ($widget) {
            'text' => Filters::text($ctx, $column, $filter),
            'range' => Filters::range($ctx, $column, $filter),
            'boolean' => Filters::boolean($ctx, $column, $filter),
            'daterange' => Filters::dateRange($ctx, $column, $filter),
            'user' => Filters::in($ctx, $column, $filter, true),
            default => null,
        };
    }

    /** Workflows keep several places comma separated; no row yet means the initial place. */
    private static function workflowFilter(FilterContext $ctx, array $filter, array $initial): ?string
    {
        $values = array_values(array_filter(array_map('strval', (array) ($filter['values'] ?? [])), static fn ($v) => $v !== ''));
        if (!$values) {
            return null;
        }
        $col = $ctx->column('place');
        $parts = array_map(static fn ($v) => "FIND_IN_SET({$ctx->param($v)}, $col) > 0", $values);
        if (array_intersect($values, $initial)) {
            $parts[] = "$col IS NULL";
        }

        return '(' . implode(' OR ', $parts) . ')';
    }

    /** Schema entries in the same shape as class fields. */
    public static function schema(): array
    {
        $out = [];
        foreach (self::FIELDS as $name => $info) {
            $out[$name] = [
                'name' => $name,
                'type' => $info['type'],
                'title' => $info['title'],
                'system' => true,
                'localized' => false,
                'capabilities' => ['grid' => true, 'sortable' => true, 'filterable' => true, 'editable' => false, 'searchable' => $info['search']],
                'filterWidgets' => $info['widgets'],
            ];
        }

        return $out;
    }
}
