<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Report;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\Tool\SettingsStore;

/**
 * Saved report definitions, kept in Catlyn's settings store. On first use it adds a few
 * starter reports for the classes that have the fields they need.
 */
class ReportRepository
{
    private const SCOPE = 'catlyn_workspace_reports';
    private const SEEDED = 'catlyn_workspace_reports_seeded';

    /** @return list<array> sorted by group, then name */
    public function all(): array
    {
        $this->seed();
        $reports = [];
        foreach (SettingsStore::getIdsByScope(self::SCOPE) as $id) {
            if ($report = $this->find(substr((string) $id, strlen(self::SCOPE) + 1))) {
                $reports[] = $report;
            }
        }
        usort($reports, static fn (array $a, array $b) => [strtolower($a['group']), strtolower($a['name'])] <=> [strtolower($b['group']), strtolower($b['name'])]);

        return $reports;
    }

    public function find(string $id): ?array
    {
        $entry = SettingsStore::get($this->key($id), self::SCOPE);
        $data = $entry ? json_decode((string) $entry->getData(), true) : null;

        return is_array($data) ? $data : null;
    }

    /** Saves a normalized definition; gives it an id from its name when it has none. */
    public function save(array $report, ?int $userId = null): array
    {
        if (($report['id'] ?? '') === '') {
            $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($report['name'])), '-') ?: 'report';
            $base = substr($base, 0, 50);
            $base = in_array($base, ['fields', 'preview'], true) ? $base . '-report' : $base;
            $id = $base;
            for ($n = 2; $this->find($id); ++$n) {
                $id = $base . '-' . $n;
            }
            $report['id'] = $id;
        }
        $report['modifiedAt'] = time();
        $report['modifiedBy'] = $userId;
        SettingsStore::set($this->key($report['id']), (string) json_encode($report, JSON_UNESCAPED_UNICODE), 'string', self::SCOPE);

        return $report;
    }

    public function delete(string $id): void
    {
        SettingsStore::delete($this->key($id), self::SCOPE);
    }

    private function key(string $id): string
    {
        return self::SCOPE . '_' . $id;
    }

    /** Starter reports, once per installation: removing them later keeps them removed. */
    private function seed(): void
    {
        if (SettingsStore::get(self::SEEDED, self::SCOPE . '_meta')) {
            return;
        }
        SettingsStore::set(self::SEEDED, '1', 'string', self::SCOPE . '_meta');

        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $fields = ReportFields::of($class);
            $has = static fn (string ...$names) => !array_diff($names, array_keys($fields));
            $title = (string) ($class->getTitle() ?: $class->getName());
            $starters = [];
            foreach ($fields as $f) {
                if ($f['kind'] === ReportFields::RELATION) {
                    $starters[] = ['name' => sprintf('%s by %s', $title, strtolower($f['title'])), 'type' => 'grouped', 'groupBy' => $f['name'], 'chart' => 'bar', 'description' => sprintf('How the %s objects spread across %s.', $title, strtolower($f['title']))];
                    break;
                }
            }
            if ($has('brand')) {
                $starters[] = ['name' => sprintf('%s by brand', $title), 'type' => 'grouped', 'groupBy' => 'brand', 'chart' => 'bar', 'limit' => 15, 'description' => 'The brands with the most objects.'];
                if ($has('price')) {
                    $starters[] = ['name' => 'Average price by brand', 'type' => 'grouped', 'groupBy' => 'brand', 'metric' => 'avg', 'metricField' => 'price', 'chart' => 'bar', 'limit' => 15, 'description' => 'Average list price per brand.'];
                }
            }
            if (count($starters) === 0) {
                continue; // only classes that look like a catalogue get starters
            }
            $starters[] = ['name' => sprintf('New %s per month', $title), 'type' => 'grouped', 'groupBy' => '@creationDate', 'bucket' => 'month', 'chart' => 'line', 'description' => 'Objects created each month.'];
            $starters[] = ['name' => sprintf('%s: published vs. draft', $title), 'type' => 'grouped', 'groupBy' => '@published', 'chart' => 'bar'];
            foreach ($fields as $f) {
                if ($f['kind'] === ReportFields::IMAGE) {
                    $columns = array_values(array_filter(['sku', 'name', 'brand', '@modificationDate'], static fn ($c) => isset($fields[$c])));
                    $starters[] = ['name' => sprintf('%s without %s', $title, strtolower($f['title'])), 'type' => 'list', 'columns' => $columns ?: ['@key'], 'conditions' => [['field' => $f['name'], 'op' => 'empty']], 'description' => 'Objects that still need a picture.'];
                    break;
                }
            }

            foreach ($starters as $starter) {
                try {
                    $this->save(ReportDefinition::normalize($starter + ['class' => $class->getName(), 'group' => $title], static fn () => $class));
                } catch (\Throwable) {
                    // a starter that doesn't fit this class is skipped
                }
            }
        }
    }
}
