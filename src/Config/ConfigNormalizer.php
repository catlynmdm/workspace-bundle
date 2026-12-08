<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Config;

/**
 * Checks a class configuration against the schema. Used on save and on read,
 * so stale entries (renamed fields, removed widgets) are dropped quietly.
 */
class ConfigNormalizer
{
    public const RENDERERS = ['badge', 'chip', 'mono', 'two-line', 'thumbnail', 'relative'];

    public function __construct(private int $defaultPageSize)
    {
    }

    public function normalize(array $schema, array $config): array
    {
        // nested filter fields only ever pass the filterable check
        $all = $schema['fields'] + $schema['systemFields'] + ($schema['filterFields'] ?? []);
        $can = static fn (string $field, string $what) => !empty($all[$field]['capabilities'][$what]);
        $grid = $config['grid'] ?? [];

        $groups = [];
        foreach ($grid['groups'] ?? [] as $group) {
            $id = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($group['id'] ?? '')));
            if ($id !== '' && !isset($groups[$id])) {
                $groups[$id] = ['id' => $id, 'label' => $this->text($group['label'] ?? $id, 80)];
            }
        }
        if (!$groups) {
            $groups['main'] = ['id' => 'main', 'label' => $schema['class']['title']];
        }

        $columns = [];
        foreach ($grid['columns'] ?? [] as $column) {
            $field = (string) ($column['field'] ?? '');
            if (!$can($field, 'grid') || isset($columns[$field])) {
                continue;
            }
            $columns[$field] = array_filter([
                'field' => $field,
                'group' => isset($groups[$column['group'] ?? '']) ? $column['group'] : array_key_first($groups),
                'label' => isset($column['label']) ? $this->text($column['label'], 100) : null,
                'width' => isset($column['width']) && is_numeric($column['width']) ? max(40, min(800, (int) $column['width'])) : null,
                'sortable' => isset($column['sortable']) ? (bool) $column['sortable'] : null,
                'pinned' => in_array($column['pinned'] ?? null, ['left', 'right'], true) ? $column['pinned'] : null,
                'renderer' => in_array($column['renderer'] ?? null, self::RENDERERS, true) ? $column['renderer'] : null,
                // a second, smaller line under the value, e.g. the EAN under the SKU
                'sub' => isset($column['sub']) && $column['sub'] !== $field && $can((string) $column['sub'], 'grid') ? (string) $column['sub'] : null,
            ], static fn ($v) => $v !== null);
        }

        $sortField = $grid['defaultSort']['field'] ?? null;
        $defaultSort = $sortField && $can($sortField, 'sortable')
            ? ['field' => $sortField, 'direction' => ($grid['defaultSort']['direction'] ?? '') === 'desc' ? 'desc' : 'asc']
            : ['field' => '@modificationDate', 'direction' => 'desc'];

        $filters = [];
        foreach ($config['filters'] ?? [] as $filter) {
            $field = (string) ($filter['field'] ?? '');
            $widgets = $all[$field]['filterWidgets'] ?? [];
            if (!$widgets || !$can($field, 'filterable') || isset($filters[$field])) {
                continue;
            }
            $filters[$field] = array_filter([
                'field' => $field,
                'widget' => in_array($filter['widget'] ?? null, $widgets, true) ? $filter['widget'] : $widgets[0],
                'label' => isset($filter['label']) && $filter['label'] !== '' ? $this->text($filter['label'], 100) : null,
                'placeholder' => isset($filter['placeholder']) && $filter['placeholder'] !== '' ? $this->text($filter['placeholder'], 100) : null,
                'more' => (bool) ($filter['more'] ?? false),
            ], static fn ($v) => $v !== null);
        }

        $search = array_values(array_unique(array_filter(
            array_map('strval', (array) ($config['search']['fields'] ?? [])),
            static fn ($f) => $can($f, 'searchable')
        )));

        // keyed by layout panel name, so they also apply to custom layouts using the same names
        $sections = [];
        foreach ($config['detail']['sections'] ?? [] as $section) {
            $id = substr(preg_replace('/[^A-Za-z0-9_.-]/', '', (string) ($section['id'] ?? '')), 0, 100);
            if ($id === '' || isset($sections[$id])) {
                continue;
            }
            $sections[$id] = array_filter([
                'id' => $id,
                'title' => isset($section['title']) && $section['title'] !== '' ? $this->text($section['title'], 100) : null,
                'hidden' => !empty($section['hidden']) ? true : null,
                'columns' => in_array($section['columns'] ?? null, [1, 2], true) ? $section['columns'] : null,
                // one tab per field, e.g. related products, up-sell and accessories
                'display' => ($section['display'] ?? null) === 'tabs' ? 'tabs' : null,
            ], static fn ($v) => $v !== null);
        }

        // header: small badges next to the title (e.g. a source field) and a meta line under it
        $header = [];
        foreach (['badges' => 3, 'meta' => 4] as $part => $max) {
            $header[$part] = array_slice(array_values(array_unique(array_filter(
                array_map('strval', (array) ($config['detail']['header'][$part] ?? [])),
                static fn ($f) => isset($schema['fields'][$f]) && $can($f, 'grid')
            ))), 0, $max);
        }

        $title = $grid['titleField'] ?? null;
        $identifier = $grid['identifierField'] ?? null;

        return [
            'grid' => [
                'titleField' => $title && $can($title, 'grid') ? $title : null,
                'identifierField' => $identifier && $can($identifier, 'grid') ? $identifier : null,
                'groups' => array_values($groups),
                'columns' => array_values($columns),
                'defaultSort' => $defaultSort,
                'pageSize' => max(10, min(500, (int) ($grid['pageSize'] ?? $this->defaultPageSize))),
            ],
            'filters' => array_values($filters),
            // global search (Ctrl+K) can leave a class out; its own list search still works
            'search' => ['fields' => $search, 'global' => (bool) ($config['search']['global'] ?? true)],
            // false hides the class from the sidebar; links and the API still work
            'menu' => (bool) ($config['menu'] ?? true),
            'detail' => ['header' => $header, 'sections' => array_values($sections)],
        ];
    }

    private function text(mixed $value, int $max): string
    {
        return mb_substr(trim((string) $value), 0, $max);
    }
}
