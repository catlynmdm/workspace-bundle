<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Config;

/**
 * A usable configuration for any class, built only from its schema.
 */
class DefaultConfigFactory
{
    private const MAX_DEFAULT_FIELDS = 6;
    private const MAX_VISIBLE_FILTERS = 5;

    public function create(array $schema): array
    {
        $fields = array_filter(
            $schema['fields'],
            static fn (array $f) => $f['capabilities']['grid'] && !$f['invisible']
        );

        $image = $this->first($fields, static fn ($f) => $f['type'] === 'image');
        $title = $this->first($fields, static fn ($f) => $f['type'] === 'input' && $f['localized'])
            ?? $this->first($fields, static fn ($f) => $f['type'] === 'input');
        $identifier = $this->first($fields, static fn ($f) => $f['type'] === 'input' && !empty($f['config']['unique']))
            ?? $this->first($fields, static fn ($f) => $f['type'] === 'input' && !$f['localized'] && $f['mandatory'] && $f['name'] !== $title);

        $columns = [];
        $groups = [['id' => 'main', 'label' => $schema['class']['title']]];

        $columns[] = ['field' => '@completeness', 'group' => 'main', 'width' => 100];
        if ($image) {
            $columns[] = ['field' => $image, 'group' => 'main', 'width' => 72, 'renderer' => 'thumbnail'];
        }
        if ($identifier) {
            $columns[] = ['field' => $identifier, 'group' => 'main', 'width' => 160, 'renderer' => 'mono'];
        }
        $columns[] = ['field' => $title ?? '@key', 'group' => 'main', 'width' => 300];

        $used = array_filter([$image, $identifier, $title]);
        $count = 0;
        foreach ($fields as $name => $field) {
            if (in_array($name, $used, true) || in_array($field['type'], ['wysiwyg', 'textarea'], true)) {
                continue;
            }
            if (++$count > self::MAX_DEFAULT_FIELDS) {
                break;
            }
            $columns[] = ['field' => $name, 'group' => 'main'];
        }

        $groups[] = ['id' => 'system', 'label' => 'Status'];
        $columns[] = isset($schema['systemFields']['@workflow'])
            ? ['field' => '@workflow', 'group' => 'system', 'width' => 130]
            : ['field' => '@published', 'group' => 'system', 'width' => 110, 'renderer' => 'badge'];
        $columns[] = ['field' => '@modificationDate', 'group' => 'system', 'width' => 150, 'renderer' => 'relative'];

        return [
            'grid' => [
                'titleField' => $title ?? '@key',
                'identifierField' => $identifier,
                'groups' => $groups,
                'columns' => $columns,
                'defaultSort' => ['field' => '@modificationDate', 'direction' => 'desc'],
            ],
            'filters' => $this->filters($schema, $columns, array_filter([$identifier, $title])),
            'search' => ['fields' => array_values(array_filter([$identifier, $title, '@key']))],
            'detail' => ['header' => ['badges' => [], 'meta' => []], 'sections' => []],
        ];
    }

    /** Text filters for the identifier and title, then facets for the shown columns; the rest goes under "More". */
    public function filters(array $schema, array $columns, array $textFields = []): array
    {
        $all = $schema['fields'] + $schema['systemFields'];
        $facets = ['multiselect', 'select', 'boolean', 'range', 'daterange', 'relation'];
        $filters = [];
        $visible = 0;

        foreach ($textFields as $name) {
            if (!empty($all[$name]['capabilities']['filterable']) && in_array('text', $all[$name]['filterWidgets'] ?? [], true)) {
                $filters[$name] = ['field' => $name, 'widget' => 'text', 'more' => ++$visible > self::MAX_VISIBLE_FILTERS];
            }
        }
        foreach ($columns as $column) {
            $field = $all[$column['field']] ?? null;
            $widget = $field['filterWidgets'][0] ?? null;
            if (!$widget || empty($field['capabilities']['filterable']) || isset($filters[$column['field']])
                || in_array($column['field'], ['@modificationDate', '@completeness'], true)) {
                continue;
            }
            $isFacet = in_array($widget, $facets, true);
            $filters[$column['field']] = [
                'field' => $column['field'],
                'widget' => $widget,
                'more' => !$isFacet || ++$visible > self::MAX_VISIBLE_FILTERS,
            ];
        }
        $filters['@completeness'] = ['field' => '@completeness', 'widget' => 'range', 'more' => true];
        $filters['@modificationDate'] = ['field' => '@modificationDate', 'widget' => 'daterange', 'more' => true];

        return array_values($filters);
    }

    private function first(array $fields, callable $match): ?string
    {
        foreach ($fields as $name => $field) {
            if ($match($field)) {
                return $name;
            }
        }

        return null;
    }
}
