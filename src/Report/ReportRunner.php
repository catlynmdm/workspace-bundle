<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Report;

use Catlyn\Db;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Tool;
use Doctrine\DBAL\Connection;

/**
 * Runs a normalized report definition against the class's query view.
 *
 * Every identifier comes from ReportFields and is quoted; every value is a parameter.
 */
class ReportRunner
{
    /** Rows a grouped report returns at most (the chart shows the first `limit`). */
    private const MAX_GROUPS = 500;

    private Connection $db;

    public function __construct()
    {
        $this->db = Db::get();
    }

    public function run(array $report, ClassDefinition $class, string $language): array
    {
        $fields = ReportFields::of($class);
        $language = in_array($language, Tool::getValidLanguages(), true) ? $language : (Tool::getValidLanguages()[0] ?? 'en');
        $table = $class->getFieldDefinition('localizedfields')
            ? sprintf('object_localized_%s_%s', $class->getId(), $language)
            : sprintf('object_%s', $class->getId());

        $params = [];
        $where = [sprintf('o.%s IN (%s)', $this->db->quoteIdentifier('type'), $report['includeVariants'] ? "'object', 'variant'" : "'object'")];
        if ($report['publishedOnly']) {
            $where[] = 'o.`published` = 1';
        }
        foreach ($report['conditions'] as $condition) {
            if (isset($fields[$condition['field']])) {
                $where[] = $this->condition($fields[$condition['field']], $condition['op'], $condition['value'], $params);
            }
        }
        $from = sprintf(' FROM %s o WHERE %s', $this->db->quoteIdentifier($table), implode(' AND ', $where));
        $total = (int) $this->db->fetchOne('SELECT COUNT(*)' . $from, $params);

        return $report['type'] === 'list'
            ? $this->list($report, $fields, $from, $params, $total)
            : $this->grouped($report, $fields, $from, $params, $total);
    }

    private function col(array $field): string
    {
        return 'o.' . $this->db->quoteIdentifier($field['column']);
    }

    private function condition(array $field, string $op, ?string $value, array &$params): string
    {
        $c = $this->col($field);
        $listLike = in_array($field['kind'], [ReportFields::RELATION, ReportFields::MULTI, ReportFields::GALLERY], true);
        $nullOnly = in_array($field['kind'], [ReportFields::NUMBER, ReportFields::DATE, ReportFields::IMAGE, ReportFields::RELATION_ONE], true);
        $empty = match (true) {
            $listLike => "($c IS NULL OR $c = '' OR $c = ',')",
            $nullOnly => "$c IS NULL",
            default => "($c IS NULL OR $c = '')",
        };

        switch ($op) {
            case 'empty':
                return $empty;
            case 'notEmpty':
                return "NOT $empty";
            case 'true':
                return "$c = 1";
            case 'false':
                return "($c IS NULL OR $c = 0)";
            case 'eq':
                $params[] = $value;

                return "$c = ?";
            case 'neq':
                $params[] = $value;

                return "($c IS NULL OR $c <> ?)";
            case 'gt':
                $params[] = $value;

                return "$c > ?";
            case 'lt':
                $params[] = $value;

                return "$c < ?";
            case 'contains':
                $params[] = '%' . addcslashes((string) $value, '%_\\') . '%';

                return "$c LIKE ?";
            case 'has':
                $params[] = '%,' . addcslashes((string) $value, '%_\\') . ',%';

                return "$c LIKE ?";
            case 'before':
                $params[] = (int) strtotime($value . ' 00:00:00');

                return "$c < ?";
            case 'after':
                $params[] = (int) strtotime($value . ' 00:00:00') + 86400;

                return "$c >= ?";
        }

        return '1 = 1';
    }

    private function grouped(array $report, array $fields, string $from, array $params, int $total): array
    {
        $group = $fields[$report['groupBy']];
        $metricField = $report['metricField'] ? $fields[$report['metricField']] : null;
        $fn = $report['metric'];
        $c = $this->col($group);

        $values = [];
        if (in_array($group['kind'], [ReportFields::RELATION, ReportFields::MULTI], true)) {
            // one object counts once for each of its values
            $select = 'SELECT ' . $c . ' AS g' . ($metricField ? ', ' . $this->col($metricField) . ' AS m' : '');
            $acc = [];
            foreach ($this->db->iterateAssociative($select . $from, $params) as $row) {
                $members = array_values(array_filter(explode(',', (string) $row['g']), static fn ($v) => $v !== ''));
                foreach ($members ?: [null] as $member) {
                    $k = $member ?? "\0";
                    $acc[$k] ??= ['n' => 0, 'sum' => 0.0, 'cnt' => 0, 'min' => null, 'max' => null];
                    ++$acc[$k]['n'];
                    if ($metricField && $row['m'] !== null) {
                        $m = (float) $row['m'];
                        $acc[$k]['sum'] += $m;
                        ++$acc[$k]['cnt'];
                        $acc[$k]['min'] = $acc[$k]['min'] === null ? $m : min($acc[$k]['min'], $m);
                        $acc[$k]['max'] = $acc[$k]['max'] === null ? $m : max($acc[$k]['max'], $m);
                    }
                }
            }
            foreach ($acc as $k => $a) {
                $values[$k === "\0" ? '' : (string) $k] = match ($fn) {
                    'count' => $a['n'],
                    'sum' => $a['sum'],
                    'avg' => $a['cnt'] ? $a['sum'] / $a['cnt'] : null,
                    'min' => $a['min'],
                    'max' => $a['max'],
                    default => $a['n'],
                };
            }
        } else {
            $expr = match ($group['kind']) {
                ReportFields::DATE => sprintf("FROM_UNIXTIME(%s, '%s')", $c, $report['bucket'] === 'year' ? '%Y' : '%Y-%m'),
                ReportFields::BOOL => "COALESCE($c, 0)",
                default => $c,
            };
            $metric = $fn === 'count' ? 'COUNT(*)' : sprintf('%s(%s)', strtoupper($fn), $this->col($metricField));
            $rows = $this->db->fetchAllNumeric(sprintf('SELECT %s AS g, %s AS v%s GROUP BY g', $expr, $metric, $from), $params);
            foreach ($rows as [$g, $v]) {
                $key = $g === null || $g === '' ? null : (string) $g;
                $values[$key ?? ''] = $v === null ? null : (float) $v;
            }
            if (array_key_exists('', $values)) {
                $values = ['' => $values['']] + $values;
            }
        }

        $labels = $this->labels($group, array_filter(array_keys($values), static fn ($k) => $k !== ''));
        $rows = [];
        foreach ($values as $key => $value) {
            if (!is_int($value) && !is_float($value)) {
                continue; // a group with no value to measure: nothing to show
            }
            $key = $key === '' ? null : (string) $key;
            $rows[] = ['key' => $key, 'label' => $key === null ? null : ($labels[$key] ?? $key), 'value' => round((float) $value, 2)];
        }

        if ($group['kind'] === ReportFields::DATE && $report['bucket'] === 'month' && in_array($fn, ['count', 'sum'], true)) {
            $rows = $this->fillMonths($rows);
        }
        usort($rows, $report['sort'] === 'label'
            ? static fn ($a, $b) => [$a['key'] === null, (string) $a['label']] <=> [$b['key'] === null, (string) $b['label']]
            : static fn ($a, $b) => [$a['key'] === null, -($a['value'] ?? -INF)] <=> [$b['key'] === null, -($b['value'] ?? -INF)]);

        return [
            'type' => 'grouped',
            'field' => ['name' => $group['name'], 'title' => $group['title'], 'kind' => $group['kind']],
            'metric' => ['fn' => $fn, 'field' => $metricField ? ['name' => $metricField['name'], 'title' => $metricField['title']] : null],
            'rows' => array_slice($rows, 0, self::MAX_GROUPS),
            'groups' => count($rows),
            'total' => $total,
        ];
    }

    /** Months without objects show as 0, so a line over time has no false jumps. */
    private function fillMonths(array $rows): array
    {
        $months = array_filter(array_column($rows, 'key'));
        if (count($months) < 2) {
            return $rows;
        }
        $byKey = array_column($rows, null, 'key');
        $cursor = new \DateTimeImmutable(min($months) . '-01');
        $end = new \DateTimeImmutable(max($months) . '-01');
        for ($guard = 0; $cursor <= $end && $guard < 600; $cursor = $cursor->modify('+1 month'), ++$guard) {
            $k = $cursor->format('Y-m');
            $byKey[$k] ??= ['key' => $k, 'label' => $k, 'value' => 0.0];
        }

        return array_values($byKey);
    }

    /** @param list<string> $keys */
    private function labels(array $field, array $keys): array
    {
        if (!$keys) {
            return [];
        }
        switch ($field['kind']) {
            case ReportFields::OPTIONS:
            case ReportFields::MULTI:
                return array_intersect_key($field['options'] ?? [], array_flip($keys));
            case ReportFields::BOOL:
                return ['1' => 'Yes', '0' => 'No'];
            case ReportFields::RELATION:
            case ReportFields::RELATION_ONE:
                $ids = array_values(array_filter(array_map('intval', $keys)));

                return $ids ? array_map('strval', $this->db->fetchAllKeyValue(
                    'SELECT id, `key` FROM objects WHERE id IN (?)',
                    [$ids],
                    [\Doctrine\DBAL\ArrayParameterType::INTEGER]
                )) : [];
        }

        return [];
    }

    private function list(array $report, array $fields, string $from, array $params, int $total): array
    {
        $columns = array_map(static fn (string $name) => $fields[$name], array_values(array_filter($report['columns'], static fn ($n) => isset($fields[$n]))));
        $select = ['o.id AS _id', 'o.`key` AS _key'];
        foreach ($columns as $i => $f) {
            $select[] = $this->col($f) . ' AS c' . $i;
        }
        $sort = $fields[$report['sortBy']] ?? $fields['@modificationDate'];
        $sql = sprintf('SELECT %s%s ORDER BY %s %s, o.id LIMIT %d', implode(', ', $select), $from, $this->col($sort), $report['sortDir'] === 'asc' ? 'ASC' : 'DESC', (int) $report['limit']);
        $raw = $this->db->fetchAllAssociative($sql, $params);

        // labels for related objects and assets, in one query each
        $objectIds = $assetIds = [];
        foreach ($raw as $row) {
            foreach ($columns as $i => $f) {
                $v = $row['c' . $i];
                if ($v === null || $v === '') {
                    continue;
                }
                if (in_array($f['kind'], [ReportFields::RELATION, ReportFields::RELATION_ONE], true)) {
                    array_push($objectIds, ...array_map('intval', array_filter(explode(',', (string) $v))));
                } elseif ($f['kind'] === ReportFields::IMAGE) {
                    $assetIds[] = (int) $v;
                }
            }
        }
        $objects = $objectIds ? $this->db->fetchAllKeyValue('SELECT id, `key` FROM objects WHERE id IN (?)', [array_values(array_unique($objectIds))], [\Doctrine\DBAL\ArrayParameterType::INTEGER]) : [];
        $assets = $assetIds ? $this->db->fetchAllKeyValue('SELECT id, filename FROM assets WHERE id IN (?)', [array_values(array_unique($assetIds))], [\Doctrine\DBAL\ArrayParameterType::INTEGER]) : [];

        $rows = [];
        foreach ($raw as $row) {
            $cells = [];
            foreach ($columns as $i => $f) {
                $cells[$f['name']] = $this->cell($f, $row['c' . $i], $objects, $assets);
            }
            $rows[] = ['id' => (int) $row['_id'], 'key' => (string) $row['_key'], 'cells' => $cells];
        }

        return [
            'type' => 'list',
            'columns' => array_map(static fn (array $f) => ['name' => $f['name'], 'title' => $f['title'], 'kind' => $f['kind']], $columns),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    private function cell(array $field, mixed $value, array $objects, array $assets): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        $split = static fn ($v) => array_values(array_filter(explode(',', (string) $v), static fn ($x) => $x !== ''));

        return match ($field['kind']) {
            ReportFields::NUMBER => (float) $value,
            ReportFields::BOOL => (bool) $value,
            ReportFields::DATE => date('Y-m-d', (int) $value),
            ReportFields::OPTIONS => $field['options'][(string) $value] ?? (string) $value,
            ReportFields::MULTI => implode(', ', array_map(static fn ($v) => $field['options'][$v] ?? $v, $split($value))) ?: null,
            ReportFields::RELATION, ReportFields::RELATION_ONE => implode(', ', array_map(static fn ($id) => $objects[(int) $id] ?? '#' . $id, $split($value))) ?: null,
            ReportFields::IMAGE => $assets[(int) $value] ?? '#' . $value,
            ReportFields::GALLERY => count($split($value)),
            default => (string) $value,
        };
    }
}
