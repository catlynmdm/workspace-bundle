<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;
use Vezo\CatlynWorkspaceBundle\Workflow\WorkflowService;

/**
 * Average completeness, objects below a threshold, objects without their main image and
 * objects waiting for review. Image field and review places can be set per widget.
 */
class QualityWidget extends AbstractWidget
{
    public function __construct(private ChannelRepository $channels, private WorkflowService $workflows)
    {
    }

    public function name(): string
    {
        return 'quality';
    }

    public function describe(): array
    {
        return ['size' => 1, 'class' => true, 'options' => ['threshold' => 60, 'imageField' => null, 'reviewPlaces' => null]];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $total = (int) $this->objects($context)->select('COUNT(*)')->fetchOne();
        $threshold = max(1, min(100, (int) $context->option('threshold', 60)));

        return [
            'total' => $total,
            'completeness' => $this->completeness($context, $threshold),
            'missingImage' => $this->missingImage($context),
            'awaitingReview' => $this->awaitingReview($context),
        ];
    }

    private function completeness(WidgetContext $context, int $threshold): ?array
    {
        $channel = $this->channels->resolve($context->channel);
        if (!$channel) {
            return null;
        }
        $row = $this->objects($context)
            ->select('AVG(c.score) AS avg', 'COALESCE(SUM(c.score < :t), 0) AS below', 'COUNT(c.score) AS scored')
            ->innerJoin('o', CompletenessStore::TABLE, 'c', 'c.object_id = o.id AND c.channel = :ch AND c.locale = :loc')
            ->setParameter('t', $threshold)
            ->setParameter('ch', $channel['code'])
            ->setParameter('loc', $context->locale)
            ->fetchAssociative();
        if (!(int) $row['scored']) {
            return null;
        }

        return [
            'average' => (int) round((float) $row['avg']),
            'below' => (int) $row['below'],
            'threshold' => $threshold,
            'channel' => $channel['code'],
        ];
    }

    private function missingImage(WidgetContext $context): ?array
    {
        $fields = $context->schema['fields'];
        $name = $context->option('imageField');
        $field = $name ? ($fields[$name] ?? null) : null;
        foreach ($name ? [] : $fields as $candidate) {
            if (in_array($candidate['type'], ['image', 'hotspotimage'], true) && !$candidate['localized']) {
                $field = $candidate;
                break;
            }
        }
        if (!$field || $field['localized'] || !in_array($field['type'], ['image', 'hotspotimage'], true)) {
            return null;
        }

        // hotspot images keep the asset id in a "<field>__image" column
        $column = $field['type'] === 'hotspotimage' ? $field['name'] . '__image' : $field['name'];
        $count = $this->objects($context)
            ->select('COUNT(*)')
            ->innerJoin('o', 'object_query_' . $context->classId(), 'q', 'q.oo_id = o.id')
            ->andWhere('q.' . \Catlyn\Db\Helper::quoteIdentifier($this->db, $column) . ' IS NULL')
            ->fetchOne();

        return ['count' => (int) $count, 'field' => $field['name'], 'fieldTitle' => $field['title']];
    }

    private function awaitingReview(WidgetContext $context): ?array
    {
        $workflow = $this->workflows->forClass($context->schema['class']['name'])[0] ?? null;
        if (!$workflow) {
            return null;
        }
        $wanted = $context->option('reviewPlaces');
        $places = array_values(array_filter(
            $workflow['places'],
            static fn ($p) => is_array($wanted) && $wanted ? in_array($p['place'], $wanted, true) : (bool) preg_match('/review|prüf/i', $p['place'] . ' ' . $p['label'])
        ));
        if (!$places) {
            return null;
        }

        $qb = $this->objects($context)
            ->select('COUNT(DISTINCT o.id)')
            ->innerJoin('o', 'element_workflow_state', 's', "s.cid = o.id AND s.ctype = 'object' AND s.workflow = :wf")
            ->setParameter('wf', $workflow['name']);
        $or = [];
        foreach ($places as $i => $place) {
            $or[] = "FIND_IN_SET(:p{$i}, s.place)";
            $qb->setParameter("p{$i}", $place['place']);
        }
        $qb->andWhere('(' . implode(' OR ', $or) . ')');

        return [
            'count' => (int) $qb->fetchOne(),
            'workflow' => $workflow['name'],
            'places' => array_map(static fn ($p) => ['place' => $p['place'], 'label' => $p['label']], $places),
        ];
    }
}
