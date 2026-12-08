<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\CategoryTree;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;
use Vezo\CatlynWorkspaceBundle\Query\ObjectLabelResolver;

/**
 * New objects per day, split by top-level category. Objects in several categories under
 * the same top level count once there; the smallest groups are folded into "other".
 */
class NewPerDayWidget extends AbstractWidget
{
    private const MAX_DAYS = 92;
    private const MAX_SERIES = 6;
    private const MAX_ROWS = 200000;

    public function __construct(private CategoryTree $categories, private ObjectLabelResolver $labels)
    {
    }

    public function name(): string
    {
        return 'new_per_day';
    }

    public function describe(): array
    {
        return ['size' => 2, 'class' => true, 'options' => ['categoryField' => null, 'view' => 'chart']];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $end = $context->to ?? strtotime('tomorrow');
        $start = max($context->from ?? 0, strtotime('-' . (self::MAX_DAYS - 1) . ' days', $end - 1) ?: 0);
        $start = strtotime('today', $start);

        $days = [];
        for ($day = $start; $day < $end; $day = strtotime('+1 day', $day)) {
            $days[date('Y-m-d', $day)] = [];
        }

        $field = $this->categories->field($context->schema, $context->option('categoryField'));
        $qb = $this->objects($context, false)
            ->andWhere('o.creationDate >= :start AND o.creationDate < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setMaxResults(self::MAX_ROWS);
        if ($field) {
            $qb->select('o.id', 'o.creationDate', 'r.dest_id')
                ->leftJoin('o', 'object_relations_' . $context->classId(), 'r', "r.src_id = o.id AND r.fieldname = :f AND r.ownertype = 'object' AND r.type = 'object'")
                ->setParameter('f', $field['name']);
        } else {
            $qb->select('o.id', 'o.creationDate', 'NULL AS dest_id');
        }
        $rows = $qb->fetchAllAssociative();

        $tops = $this->categories->topLevel(array_filter(array_column($rows, 'dest_id')));
        $seen = [];
        $totals = [];
        foreach ($rows as $row) {
            $group = $row['dest_id'] ? (string) $tops[(int) $row['dest_id']] : 'none';
            $key = $row['id'] . '|' . $group;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $day = date('Y-m-d', (int) $row['creationDate']);
            $days[$day][$group] = ($days[$day][$group] ?? 0) + 1;
            $totals[$group] = ($totals[$group] ?? 0) + 1;
        }

        // largest groups get their own series, "none" always stays separate
        $none = $totals['none'] ?? 0;
        unset($totals['none']);
        arsort($totals);
        $named = array_map('strval', array_slice(array_keys($totals), 0, self::MAX_SERIES));
        $labels = $this->labels->resolve(array_map('intval', $named), $context->locale);

        $series = [];
        foreach ($named as $group) {
            $series[] = ['id' => (string) $group, 'label' => $labels[(int) $group]['label'] ?? (string) $group];
        }
        if (count($totals) > count($named)) {
            $series[] = ['id' => 'other', 'label' => null];
        }
        if ($none) {
            $series[] = ['id' => 'none', 'label' => null];
        }

        $out = [];
        foreach ($days as $day => $counts) {
            $values = [];
            foreach ($counts as $group => $n) {
                $id = in_array((string) $group, $named, true) || $group === 'none' ? (string) $group : 'other';
                $values[$id] = ($values[$id] ?? 0) + $n;
            }
            $out[] = ['day' => $day, 'values' => (object) $values];
        }

        return [
            'days' => $out,
            'series' => $series,
            'field' => $field ? ['name' => $field['name'], 'title' => $field['title']] : null,
            'capped' => $context->from === null || $context->from < $start,
            'total' => count(array_unique(array_column($rows, 'id'))),
        ];
    }
}
