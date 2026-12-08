<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Doctrine\DBAL\ParameterType;

/**
 * SQL for the filter widgets shared by several field types.
 * Each method returns an SQL fragment, or null when the filter value is empty.
 */
final class Filters
{
    public const WIDGETS = ['text', 'range', 'select', 'multiselect', 'boolean', 'daterange', 'relation', 'presence', 'user'];

    public static function text(FilterContext $ctx, string $column, array $filter): ?string
    {
        $col = $ctx->column($column);
        $op = $filter['op'] ?? 'contains';
        if ($op === 'empty') {
            return "($col IS NULL OR $col = '')";
        }
        if ($op === 'notEmpty') {
            return "($col IS NOT NULL AND $col <> '')";
        }
        $value = trim((string) ($filter['value'] ?? ''));
        if ($value === '') {
            return null;
        }

        // key/path use a binary collation, so compare lower-cased to stay case-insensitive
        $lower = mb_strtolower($value);

        return match ($op) {
            'eq' => "$col = " . $ctx->param($value),
            'starts' => "LOWER($col) LIKE " . $ctx->param(FilterContext::like($lower) . '%'),
            default => "LOWER($col) LIKE " . $ctx->param('%' . FilterContext::like($lower) . '%'),
        };
    }

    public static function range(FilterContext $ctx, string $column, array $filter): ?string
    {
        $col = $ctx->column($column);
        $parts = [];
        if (isset($filter['min']) && is_numeric($filter['min'])) {
            $parts[] = "$col >= " . $ctx->param((string) $filter['min']);
        }
        if (isset($filter['max']) && is_numeric($filter['max'])) {
            $parts[] = "$col <= " . $ctx->param((string) $filter['max']);
        }

        return $parts ? '(' . implode(' AND ', $parts) . ')' : null;
    }

    /** Plain value in a list (select, country, user id ...). */
    public static function in(FilterContext $ctx, string $column, array $filter, bool $numeric = false): ?string
    {
        $values = self::values($filter);
        if (!$values) {
            return null;
        }

        return $ctx->column($column) . ' IN (' . $ctx->listParam($numeric ? array_map('intval', $values) : $values, $numeric) . ')';
    }

    /** Columns holding ",a,b," lists (multiselect, relations): match any of the values. */
    public static function anyInList(FilterContext $ctx, string $column, array $values, string $prefix = ''): ?string
    {
        if (!$values) {
            return null;
        }
        $col = $ctx->column($column);
        $parts = array_map(
            static fn ($v) => "$col LIKE " . $ctx->param('%,' . FilterContext::like($prefix . $v) . ',%'),
            $values
        );

        return '(' . implode(' OR ', $parts) . ')';
    }

    /** Tri-state: "yes", "no" or "empty". */
    public static function boolean(FilterContext $ctx, string $column, array $filter, array $no = [0]): ?string
    {
        $col = $ctx->column($column);

        return match ($filter['is'] ?? null) {
            'yes' => "$col = 1",
            'no' => "$col IN (" . implode(',', array_map('intval', $no)) . ')',
            'empty' => "$col IS NULL",
            default => null,
        };
    }

    public static function presence(FilterContext $ctx, string $column, array $filter): ?string
    {
        $col = $ctx->column($column);

        return match ($filter['is'] ?? null) {
            'yes' => "($col IS NOT NULL AND $col <> '' AND $col <> '0')",
            'no' => "($col IS NULL OR $col = '' OR $col = '0')",
            default => null,
        };
    }

    /** Dates stored as unix timestamps. Takes from/to (Y-m-d, inclusive) or a preset. */
    public static function dateRange(FilterContext $ctx, string $column, array $filter): ?string
    {
        [$from, $to] = self::resolveDates($filter);
        $col = $ctx->column($column);
        $parts = [];
        if ($from !== null) {
            $parts[] = "$col >= " . $ctx->param($from, ParameterType::INTEGER);
        }
        if ($to !== null) {
            $parts[] = "$col <= " . $ctx->param($to, ParameterType::INTEGER);
        }

        return $parts ? '(' . implode(' AND ', $parts) . ')' : null;
    }

    /** @return array{0: ?int, 1: ?int} */
    public static function resolveDates(array $filter): array
    {
        $today = new \DateTimeImmutable('today');
        $end = static fn (\DateTimeImmutable $d) => $d->setTime(23, 59, 59)->getTimestamp();

        switch ($filter['preset'] ?? null) {
            case 'today':
                return [$today->getTimestamp(), $end($today)];
            case 'last7':
                return [$today->modify('-6 days')->getTimestamp(), $end($today)];
            case 'last30':
                return [$today->modify('-29 days')->getTimestamp(), $end($today)];
            case 'thisMonth':
                return [$today->modify('first day of this month')->getTimestamp(), $end($today->modify('last day of this month'))];
            case 'thisYear':
                return [$today->setDate((int) $today->format('Y'), 1, 1)->getTimestamp(), $end($today->setDate((int) $today->format('Y'), 12, 31))];
            case 'past':
                return [null, time()];
            case 'future':
                return [time(), null];
        }

        $parse = static function (mixed $value): ?\DateTimeImmutable {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }

            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            // createFromFormat rolls 2024-13-45 over into 2025; treat it as no date
            return $date && $date->format('Y-m-d') === $value ? $date : null;
        };
        $from = $parse($filter['from'] ?? null);
        $to = $parse($filter['to'] ?? null);

        return [$from?->getTimestamp(), $to ? $end($to) : null];
    }

    /** @return string[] */
    public static function values(array $filter): array
    {
        $values = $filter['values'] ?? (isset($filter['value']) ? [$filter['value']] : []);

        return array_values(array_filter(array_map('strval', (array) $values), static fn (string $v): bool => $v !== ''));
    }
}
