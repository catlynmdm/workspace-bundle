<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;
use Vezo\CatlynWorkspaceBundle\EventSubscriber\ObjectSourceSubscriber;

/** New objects by where they were created: workspace, classic admin, API or import. */
class SourceWidget extends AbstractWidget
{
    public function name(): string
    {
        return 'source';
    }

    public function describe(): array
    {
        return ['size' => 1, 'class' => true, 'options' => []];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $counts = $this->objects($context)
            ->select("COALESCE(s.source, 'unknown') AS source", 'COUNT(*) AS n')
            ->leftJoin('o', ObjectSourceSubscriber::TABLE, 's', 's.object_id = o.id')
            ->groupBy('source')
            ->fetchAllKeyValue();

        $sources = [];
        foreach ([...ObjectSourceSubscriber::SOURCES, 'unknown'] as $source) {
            if (!empty($counts[$source])) {
                $sources[] = ['source' => $source, 'count' => (int) $counts[$source]];
            }
        }
        usort($sources, static fn ($a, $b) => $b['count'] <=> $a['count']);

        return ['sources' => $sources, 'total' => array_sum(array_column($sources, 'count'))];
    }
}
