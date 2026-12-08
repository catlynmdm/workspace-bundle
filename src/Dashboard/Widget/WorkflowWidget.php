<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;
use Vezo\CatlynWorkspaceBundle\Workflow\WorkflowService;

/** Objects per workflow place; objects without a stored state count as the initial place. */
class WorkflowWidget extends AbstractWidget
{
    public function __construct(private WorkflowService $workflows)
    {
    }

    public function name(): string
    {
        return 'workflow';
    }

    public function describe(): array
    {
        return ['size' => 1, 'class' => true, 'options' => []];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $out = [];
        foreach ($this->workflows->forClass($context->schema['class']['name']) as $workflow) {
            $rows = $this->objects($context)
                ->select('s.place', 'COUNT(*) AS n')
                ->leftJoin('o', 'element_workflow_state', 's', "s.cid = o.id AND s.ctype = 'object' AND s.workflow = :wf")
                ->setParameter('wf', $workflow['name'])
                ->groupBy('s.place')
                ->fetchAllAssociative();

            $counts = [];
            foreach ($rows as $row) {
                // workflows (not state machines) store several places comma separated
                $places = $row['place'] !== null && $row['place'] !== '' ? explode(',', $row['place']) : $workflow['initial'];
                foreach ($places as $place) {
                    $counts[$place] = ($counts[$place] ?? 0) + (int) $row['n'];
                }
            }

            $out[] = [
                'name' => $workflow['name'],
                'label' => $workflow['label'],
                'places' => array_map(static fn ($p) => $p + ['count' => $counts[$p['place']] ?? 0], $workflow['places']),
            ];
        }

        return ['workflows' => $out];
    }
}
