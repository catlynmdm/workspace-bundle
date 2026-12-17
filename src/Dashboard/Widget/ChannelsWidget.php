<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;
use Vezo\CatlynWorkspaceBundle\I18n\DataModelLabels;

/**
 * Channel readiness of every object of the class: one cell per channel and each language the
 * channel publishes, whatever language the dashboard is shown in. Percentages are rounded down,
 * so 100 % means every object is complete. The date range does not apply: this is today's state.
 */
class ChannelsWidget extends AbstractWidget
{
    public function __construct(private ChannelRepository $channels, private ?DataModelLabels $labels = null)
    {
    }

    public function name(): string
    {
        return 'channels';
    }

    public function describe(): array
    {
        return ['size' => 1, 'class' => true, 'options' => []];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $total = (int) $this->objects($context, false)->select('COUNT(*)')->fetchOne();
        $rows = $this->objects($context, false)
            ->select('c.channel', 'c.locale', 'SUM(c.score) AS sum', 'COALESCE(SUM(c.score >= 100), 0) AS ready', 'COUNT(*) AS scored')
            ->innerJoin('o', CompletenessStore::TABLE, 'c', 'c.object_id = o.id')
            ->groupBy('c.channel', 'c.locale')
            ->fetchAllAssociative();
        $cells = [];
        foreach ($rows as $row) {
            $cells[$row['channel']][$row['locale']] = $row;
        }

        $channels = [];
        $sum = 0.0;
        $count = 0;
        foreach ($this->channels->all() as $channel) {
            $locales = [];
            $channelSum = 0.0;
            $channelCount = 0;
            foreach ($channel['activeLocales'] as $locale) {
                $row = $cells[$channel['code']][$locale] ?? null;
                if (!$row) {
                    // no rules for this channel, or not calculated yet
                    $locales[] = ['locale' => $locale, 'percent' => null, 'ready' => 0];
                    continue;
                }
                // objects without a score row count as 0 %
                $channelSum += (float) $row['sum'];
                $channelCount += $total;
                $locales[] = ['locale' => $locale, 'percent' => $this->percent((float) $row['sum'], $total), 'ready' => (int) $row['ready']];
            }
            $sum += $channelSum;
            $count += $channelCount;
            $channels[] = [
                'code' => $channel['code'],
                'name' => $this->labels ? $this->labels->label($channel['name']) : $channel['name'],
                'percent' => $channelCount ? $this->percent($channelSum, $channelCount) : null,
                'ready' => $channelCount ? $this->readyEverywhere($context, [$channel]) : null,
                'locales' => $locales,
            ];
        }

        return [
            'total' => $total,
            'percent' => $count ? $this->percent($sum, $count) : null,
            'ready' => $count ? $this->readyEverywhere($context, $this->channels->all()) : null,
            'channels' => $channels,
        ];
    }

    private function percent(float $sum, int $count): int
    {
        return $count ? (int) floor($sum / $count) : 0;
    }

    /** Objects that are complete in every language of the given channels. */
    private function readyEverywhere(WidgetContext $context, array $channels): int
    {
        $pairs = [];
        $qb = $this->objects($context, false);
        $i = 0;
        foreach ($channels as $channel) {
            foreach ($channel['activeLocales'] as $locale) {
                $pairs[] = "(c.channel = :c{$i} AND c.locale = :l{$i})";
                $qb->setParameter("c{$i}", $channel['code'])->setParameter("l{$i}", $locale);
                ++$i;
            }
        }
        if (!$pairs) {
            return 0;
        }
        $needed = (int) $this->db->fetchOne(
            'SELECT COUNT(DISTINCT CONCAT(channel, "|", locale)) FROM ' . CompletenessStore::TABLE . ' WHERE class_id = ?',
            [$context->classId()]
        );

        // complete where scored, and scored in every pair that has rules
        $sub = $qb->select('o.id')
            ->innerJoin('o', CompletenessStore::TABLE, 'c', 'c.object_id = o.id')
            ->andWhere('(' . implode(' OR ', $pairs) . ')')
            ->groupBy('o.id')
            ->having('MIN(c.score) >= 100 AND COUNT(*) >= :needed')
            ->setParameter('needed', min($needed, count($pairs)));

        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM (' . $sub->getSQL() . ') t', $sub->getParameters());
    }
}
