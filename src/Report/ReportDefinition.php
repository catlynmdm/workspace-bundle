<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Report;

use Catlyn\Model\DataObject\ClassDefinition;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/**
 * Checks a report definition from the editor and brings it into its stored shape.
 *
 * Two types, like Pimcore's custom reports without the SQL source:
 * - "grouped": objects counted (or a number field summed, averaged…) per value of a field
 * - "list": the objects that match the conditions, with the chosen columns
 */
final class ReportDefinition
{
    public const TYPES = ['grouped', 'list'];
    public const METRICS = ['count', 'sum', 'avg', 'min', 'max'];
    public const CHARTS = ['bar', 'line', 'table'];
    public const BUCKETS = ['month', 'year'];

    /**
     * @param callable(string): ?ClassDefinition $classByName
     *
     * @throws ValidationFailed
     */
    public static function normalize(array $in, callable $classByName): array
    {
        $errors = [];
        $text = static fn (string $key, int $max) => mb_substr(trim((string) ($in[$key] ?? '')), 0, $max);

        $out = [
            'id' => strtolower(trim((string) ($in['id'] ?? ''))),
            'name' => $text('name', 120),
            'group' => $text('group', 60) ?: 'General',
            'description' => $text('description', 500),
            'class' => (string) ($in['class'] ?? ''),
            'type' => in_array($in['type'] ?? null, self::TYPES, true) ? $in['type'] : 'grouped',
            'publishedOnly' => (bool) ($in['publishedOnly'] ?? false),
            'includeVariants' => (bool) ($in['includeVariants'] ?? false),
        ];
        if ($out['id'] !== '' && !preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', $out['id'])) {
            $errors['id'] = 'Use lowercase letters, digits and dashes.';
        }
        if ($out['name'] === '') {
            $errors['name'] = 'Give the report a name.';
        }
        $class = $out['class'] !== '' ? $classByName($out['class']) : null;
        if (!$class) {
            $errors['class'] = 'Pick a class.';

            throw new ValidationFailed($errors);
        }
        $fields = ReportFields::of($class);
        $field = static fn (mixed $name) => is_string($name) ? ($fields[$name] ?? null) : null;

        if ($out['type'] === 'grouped') {
            $group = $field($in['groupBy'] ?? null);
            if (!$group || !$group['group']) {
                $errors['groupBy'] = 'Pick a field to group by.';
            }
            $out['groupBy'] = $group['name'] ?? '';
            $out['bucket'] = ($group['kind'] ?? null) === ReportFields::DATE
                ? (in_array($in['bucket'] ?? null, self::BUCKETS, true) ? $in['bucket'] : 'month')
                : null;
            $out['metric'] = in_array($in['metric'] ?? null, self::METRICS, true) ? $in['metric'] : 'count';
            $out['metricField'] = null;
            if ($out['metric'] !== 'count') {
                $metric = $field($in['metricField'] ?? null);
                if (!$metric || !$metric['metric']) {
                    $errors['metricField'] = 'Pick a number field.';
                }
                $out['metricField'] = $metric['name'] ?? null;
            }
            $out['chart'] = in_array($in['chart'] ?? null, self::CHARTS, true) ? $in['chart'] : ($out['bucket'] ? 'line' : 'bar');
            $out['sort'] = in_array($in['sort'] ?? null, ['value', 'label'], true) ? $in['sort'] : ($out['bucket'] ? 'label' : 'value');
            $out['limit'] = max(3, min(100, (int) ($in['limit'] ?? 15)));
        } else {
            $columns = [];
            foreach ((array) ($in['columns'] ?? []) as $name) {
                if (($f = $field($name)) && !in_array($f['name'], $columns, true)) {
                    $columns[] = $f['name'];
                }
            }
            if (!$columns) {
                $errors['columns'] = 'Pick at least one column.';
            }
            $out['columns'] = array_slice($columns, 0, 12);
            $sortBy = $field($in['sortBy'] ?? null);
            $out['sortBy'] = $sortBy && !in_array($sortBy['kind'], [ReportFields::RELATION, ReportFields::MULTI, ReportFields::GALLERY], true) ? $sortBy['name'] : '@modificationDate';
            $out['sortDir'] = ($in['sortDir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
            $out['limit'] = max(10, min(1000, (int) ($in['limit'] ?? 200)));
            $out['chart'] = 'table';
        }

        $out['conditions'] = [];
        foreach (array_slice((array) ($in['conditions'] ?? []), 0, 10) as $i => $c) {
            $f = $field($c['field'] ?? null);
            $op = (string) ($c['op'] ?? '');
            if (!$f || !in_array($op, ReportFields::OPERATORS[$f['kind']], true)) {
                $errors["conditions.$i"] = 'Pick a field and a condition.';
                continue;
            }
            $value = in_array($op, ['empty', 'notEmpty', 'true', 'false'], true) ? null : trim((string) ($c['value'] ?? ''));
            if ($value === '' || ($value !== null && $f['kind'] === ReportFields::NUMBER && !is_numeric($value))) {
                $errors["conditions.$i"] = 'Enter a value.';
                continue;
            }
            if ($value !== null && $f['kind'] === ReportFields::DATE && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $errors["conditions.$i"] = 'Enter a date as YYYY-MM-DD.';
                continue;
            }
            $out['conditions'][] = ['field' => $f['name'], 'op' => $op, 'value' => $value];
        }

        if ($errors) {
            throw new ValidationFailed($errors);
        }

        return $out;
    }
}
