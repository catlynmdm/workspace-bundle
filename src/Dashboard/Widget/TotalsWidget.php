<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Doctrine\DBAL\ArrayParameterType;
use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\CategoryTree;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;

/** Object, published, category and user counts. The range only drives the "new" figure. */
class TotalsWidget extends AbstractWidget
{
    private const SERIES_DAYS = 90;

    public function __construct(private CategoryTree $categories)
    {
    }

    public function name(): string
    {
        return 'totals';
    }

    public function describe(): array
    {
        return ['size' => 3, 'class' => true, 'options' => ['categoryField' => null]];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $row = $this->objects($context, false)
            ->select('COUNT(*) AS total', 'COALESCE(SUM(o.published), 0) AS published', 'COALESCE(SUM(' . $context->rangeSql('o.creationDate') . '), 0) AS new')
            ->fetchAssociative();

        $tiles = [
            ['key' => 'objects', 'value' => (int) $row['total'], 'new' => (int) $row['new'], 'series' => $this->growth($context, (int) $row['total'])],
            ['key' => 'published', 'value' => (int) $row['published'], 'of' => (int) $row['total']],
        ];

        $field = $this->categories->field($context->schema, $context->option('categoryField'));
        $classIds = $field ? $this->categories->targetClassIds($field) : [];
        if ($classIds) {
            $tiles[] = [
                'key' => 'categories',
                'value' => (int) $this->db->fetchOne(
                    "SELECT COUNT(*) FROM objects WHERE classId IN (?) AND type = 'object'",
                    [$classIds],
                    [ArrayParameterType::STRING]
                ),
                'field' => $field['title'],
            ];
        }
        $tiles[] = ['key' => 'users', 'value' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM users WHERE type = 'user' AND active = 1")];

        return ['tiles' => $tiles];
    }

    /** Number of objects at the end of each day of the range, at most the last 90 days. */
    private function growth(WidgetContext $context, int $total): array
    {
        $end = $context->to ?? strtotime('tomorrow');
        $start = strtotime('today', max($context->from ?? 0, strtotime('-' . (self::SERIES_DAYS - 1) . ' days', $end - 1) ?: 0));
        $created = $this->objects($context, false)
            ->select('o.creationDate')
            ->andWhere('o.creationDate >= :start')
            ->setParameter('start', $start)
            ->fetchFirstColumn();

        $perDay = [];
        foreach ($created as $time) {
            $day = date('Y-m-d', (int) $time);
            $perDay[$day] = ($perDay[$day] ?? 0) + 1;
        }
        $count = $total - count($created);
        $series = [];
        for ($day = $start; $day < $end; $day = strtotime('+1 day', $day)) {
            $count += $perDay[date('Y-m-d', $day)] ?? 0;
            $series[] = $count;
        }

        return $series;
    }
}
