<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard;

use Catlyn\Model\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\DependencyInjection\Attribute\TaggedIterator;

/**
 * Widget registry plus the per-user layout. Users without a saved layout get the one from
 * the bundle config (catlyn_workspace.dashboard), or a built-in one for the biggest class.
 */
class DashboardService
{
    public const RANGES = ['today', '7d', '30d', '90d', 'all', 'custom'];
    private const TABLE = 'catlyn_workspace_dashboard';
    private const MAX_WIDGETS = 40;

    /** @var array<string, WidgetInterface> */
    private array $widgets = [];

    public function __construct(
        #[TaggedIterator('catlyn_workspace.dashboard_widget')] iterable $widgets,
        private Connection $db,
        private ?array $dashboardDefault = null,
    ) {
        foreach ($widgets as $widget) {
            $this->widgets[$widget->name()] = $widget;
        }
    }

    public function widget(string $name): ?WidgetInterface
    {
        return $this->widgets[$name] ?? null;
    }

    public function available(): array
    {
        $out = [];
        foreach ($this->widgets as $name => $widget) {
            $describe = $widget->describe();
            $out[] = ['type' => $name, 'options' => (object) ($describe['options'] ?? [])] + $describe;
        }

        return $out;
    }

    /** @return array{widgets: array, custom: bool} */
    public function layout(User $user): array
    {
        try {
            $stored = $this->db->fetchOne('SELECT layout FROM ' . self::TABLE . ' WHERE user_id = ?', [$user->getId()]);
        } catch (TableNotFoundException) {
            $stored = false;
        }
        if ($stored !== false) {
            return ['widgets' => $this->normalize(json_decode((string) $stored, true)['widgets'] ?? []), 'custom' => true];
        }

        return ['widgets' => $this->normalize($this->dashboardDefault['widgets'] ?? $this->builtIn()), 'custom' => false];
    }

    public function save(User $user, array $widgets): array
    {
        $widgets = $this->normalize($widgets);
        $this->db->executeStatement(
            'REPLACE INTO ' . self::TABLE . ' (user_id, layout, modified) VALUES (?, ?, ?)',
            [$user->getId(), json_encode(['widgets' => $widgets]), time()]
        );

        return ['widgets' => $widgets, 'custom' => true];
    }

    public function reset(User $user): array
    {
        $this->db->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE user_id = ?', [$user->getId()]);

        return $this->layout($user);
    }

    /** Start and end (exclusive) of a range as timestamps; null means open. */
    public function range(string $range, ?string $from = null, ?string $to = null): array
    {
        $today = strtotime('today');

        return match ($range) {
            'today' => [$today, null],
            '7d' => [strtotime('-6 days', $today), null],
            '30d' => [strtotime('-29 days', $today), null],
            '90d' => [strtotime('-89 days', $today), null],
            'custom' => [
                $from && ($f = strtotime($from)) ? $f : null,
                $to && ($t = strtotime($to)) ? strtotime('+1 day', $t) : null,
            ],
            default => [null, null],
        };
    }

    /** Drops unknown widget types and fixes bad values, so a stale layout still renders. */
    private function normalize(array $widgets): array
    {
        $out = [];
        $ids = [];
        foreach (array_slice(array_values($widgets), 0, self::MAX_WIDGETS) as $widget) {
            $type = is_array($widget) ? (string) ($widget['type'] ?? '') : '';
            if (!isset($this->widgets[$type])) {
                continue;
            }
            $defaults = $this->widgets[$type]->describe();
            $id = preg_match('/^[\w-]{1,40}$/', (string) ($widget['id'] ?? '')) ? $widget['id'] : $type . '-' . bin2hex(random_bytes(3));
            if (isset($ids[$id])) {
                $id .= '-' . bin2hex(random_bytes(2));
            }
            $ids[$id] = true;
            $range = in_array($widget['range'] ?? null, self::RANGES, true) ? $widget['range'] : '30d';
            $date = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

            $out[] = [
                'id' => $id,
                'type' => $type,
                'title' => is_string($widget['title'] ?? null) && trim($widget['title']) !== '' ? mb_substr(trim($widget['title']), 0, 80) : null,
                'class' => is_string($widget['class'] ?? null) && $widget['class'] !== '' ? $widget['class'] : null,
                'range' => $range,
                'from' => $range === 'custom' ? $date($widget['from'] ?? null) : null,
                'to' => $range === 'custom' ? $date($widget['to'] ?? null) : null,
                'size' => max(1, min(3, (int) ($widget['size'] ?? $defaults['size'] ?? 1))),
                'options' => (object) array_merge($defaults['options'] ?? [], is_array($widget['options'] ?? null) ? $widget['options'] : []),
            ];
        }

        return $out;
    }

    private function builtIn(): array
    {
        $class = $this->db->fetchOne(
            "SELECT className FROM objects WHERE type IN ('object', 'variant') AND className IS NOT NULL
             GROUP BY className ORDER BY COUNT(*) DESC LIMIT 1"
        ) ?: null;

        $widgets = [];
        foreach (['totals', 'new_per_day', 'workflow', 'recent', 'channels', 'quality', 'source'] as $type) {
            // states (workflow, quality, readiness) count every object, flows (new, recent) the last 30 days
            $range = in_array($type, ['workflow', 'quality', 'channels'], true) ? 'all' : '30d';
            $widgets[] = ['id' => $type, 'type' => $type, 'class' => $class, 'range' => $range];
        }

        return $widgets;
    }
}
