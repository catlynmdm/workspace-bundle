<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Catlyn\Tool;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\NestedFilterInterface;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceLoader;

/**
 * Reads one grid page straight from the class query views, selecting only the
 * columns the grid needs. Full objects are never loaded here.
 */
class DbalProductSearch implements ProductSearchInterface
{
    private const MAX_SEARCH_TERMS = 5;

    public function __construct(
        private Connection $db,
        private FieldTypeRegistry $fieldTypes,
        private ReferenceLoader $references,
        private ChannelRepository $channels,
    ) {
    }

    public function search(array $schema, array $config, ListingRequest $request): array
    {
        $class = ClassDefinition::getById($schema['class']['id']);
        $locale = $this->locale($request->locale);
        $fieldNames = $this->fieldNames($schema, $config, $request);
        [$qb, $channel] = $this->baseQuery($schema, $config, $request, $class, $locale);

        $total = (int) (clone $qb)->select('COUNT(*)')->executeQuery()->fetchOne();

        $select = ['o.id', 'o.`key`', 'o.path', 'o.published', 'o.modificationDate'];
        foreach ($fieldNames as $name) {
            foreach ($this->columnsFor($name, $class) as $column) {
                $select[] = $this->qualified($name, $column);
            }
        }
        $qb->select(...array_unique($select));

        $this->applySort($qb, $schema, $config, $request, $class);
        $qb->setFirstResult(($request->page - 1) * $request->pageSize)->setMaxResults($request->pageSize);

        $rows = $qb->executeQuery()->fetchAllAssociative();

        return [
            'total' => $total,
            'page' => $request->page,
            'pageSize' => $request->pageSize,
            'locale' => $locale,
            'channel' => $channel['code'] ?? null,
            'fields' => $fieldNames,
            'items' => $this->hydrate($rows, $fieldNames, $class, $locale),
        ];
    }

    public function ids(array $schema, array $config, ListingRequest $request, int $limit): array
    {
        $class = ClassDefinition::getById($schema['class']['id']);
        [$qb] = $this->baseQuery($schema, $config, $request, $class, $this->locale($request->locale));
        $qb->select('o.id');
        $this->applySort($qb, $schema, $config, $request, $class);
        $qb->setMaxResults($limit);

        return array_map('intval', $qb->executeQuery()->fetchFirstColumn());
    }

    /** Query view, completeness join, filters, search and an optional id list. */
    private function baseQuery(array $schema, array $config, ListingRequest $request, ClassDefinition $class, string $locale): array
    {
        $qb = $this->db->createQueryBuilder()
            ->from(\Catlyn\Db\Helper::quoteIdentifier($this->db, $this->view($schema, $locale)), 'o')
            ->where("o.type IN ('object', 'variant')");

        // the primary key makes this join at most one row per object
        $channel = $this->channels->resolve($request->channel);
        $qb->leftJoin('o', CompletenessStore::TABLE, 'c', 'c.object_id = o.id AND c.channel = :c_channel AND c.locale = :c_locale')
            ->setParameter('c_channel', $channel['code'] ?? '')
            ->setParameter('c_locale', $locale);
        // the primary key (cid, ctype, workflow) keeps this one row per object too
        if (isset($schema['systemFields']['@workflow'])) {
            $qb->leftJoin('o', 'element_workflow_state', 'w', "w.cid = o.id AND w.ctype = 'object' AND w.workflow = :w_name")
                ->setParameter('w_name', $schema['systemFields']['@workflow']['config']['workflow']);
        }

        $ctx = new FilterContext($qb, $this->db);
        $this->applyFilters($ctx, $schema, $config, $request->filters, $class, $locale);
        $this->applySearch($ctx, $config, $request->query, $class);
        if ($request->userId !== null) {
            $this->applyWorkspaces($ctx, $request->userId);
        }
        if ($request->ids !== null) {
            $ctx->where($request->ids ? 'o.id IN (' . $ctx->listParam(array_map('intval', $request->ids), true) . ')' : '1 = 0');
        }

        return [$qb, $channel];
    }

    /** Requested columns (a saved view may pick any grid field), else the configured ones. */
    private function fieldNames(array $schema, array $config, ListingRequest $request): array
    {
        if ($request->fields !== null) {
            $known = $schema['fields'] + $schema['systemFields'];
            $names = array_filter($request->fields, static fn ($f) => !empty($known[$f]['capabilities']['grid']));
        } else {
            $names = array_map(static fn (array $c) => $c['field'], $config['grid']['columns']);
        }
        foreach ($config['grid']['columns'] as $column) {
            if (isset($column['sub']) && in_array($column['field'], $names, true)) {
                $names[] = $column['sub'];
            }
        }
        foreach (['titleField', 'identifierField'] as $key) {
            if (!empty($config['grid'][$key])) {
                $names[] = $config['grid'][$key];
            }
        }

        return array_values(array_unique($names));
    }

    private function applyFilters(FilterContext $ctx, array $schema, array $config, array $filters, ClassDefinition $class, string $locale): void
    {
        $configured = [];
        foreach ($config['filters'] ?? [] as $f) {
            $configured[$f['field']] = $f['widget'];
        }

        foreach ($filters as $field => $filter) {
            $info = $schema['systemFields'][$field] ?? $schema['fields'][$field] ?? $schema['filterFields'][$field] ?? null;
            if (!is_array($filter) || !$info || empty($info['capabilities']['filterable'])) {
                continue;
            }
            $widgets = $info['filterWidgets'] ?? [];
            $widget = $filter['widget'] ?? $configured[$field] ?? $widgets[0] ?? null;
            if (!in_array($widget, $widgets, true)) {
                $widget = $widgets[0] ?? null;
            }
            if ($widget === null) {
                continue;
            }

            if (SystemFields::has($field)) {
                $sql = SystemFields::buildFilter($ctx, $field, $widget, $filter, $info);
            } elseif (!empty($info['nested'])) {
                [$container, $path] = explode('.', $field, 2);
                $definition = $this->definition($class, $container);
                $type = $definition ? $this->fieldTypes->get($definition) : null;
                $sql = $type instanceof NestedFilterInterface
                    ? $type->buildNestedFilter($ctx, $definition, $path, $widget, $filter, $class->getId(), $locale)
                    : null;
            } else {
                $definition = $this->definition($class, $field);
                $sql = $definition ? $this->fieldTypes->get($definition)->buildFilter($ctx, $definition, $widget, $filter) : null;
            }
            if ($sql !== null) {
                $ctx->where($sql);
            }
        }
    }

    private function applyWorkspaces(FilterContext $ctx, int $userId): void
    {
        $user = User::getById($userId);
        if (!$user instanceof User) {
            $ctx->where('1 = 0');

            return;
        }
        if ($condition = ObjectWorkspaces::condition($user, $ctx->builder(), $this->db)) {
            $ctx->where($condition);
        }
    }

    /** Every term has to match at least one of the search fields. */
    private function applySearch(FilterContext $ctx, array $config, ?string $query, ClassDefinition $class): void
    {
        $query = trim((string) $query);
        if ($query === '') {
            return;
        }

        $columns = [];
        foreach ($config['search']['fields'] ?? [] as $field) {
            if (SystemFields::has($field)) {
                if (SystemFields::FIELDS[$field]['search']) {
                    $columns[] = SystemFields::column($field);
                }
                continue;
            }
            $definition = $this->definition($class, $field);
            if ($definition) {
                array_push($columns, ...$this->fieldTypes->get($definition)->getSearchColumns($definition));
            }
        }
        $columns = array_unique($columns ?: ['key']);

        $terms = array_slice(array_unique(preg_split('/\s+/', $query)), 0, self::MAX_SEARCH_TERMS);
        foreach ($terms as $term) {
            $like = $ctx->param('%' . FilterContext::like(mb_strtolower($term)) . '%');
            $parts = array_map(static fn ($c) => 'LOWER(' . $ctx->column($c) . ') LIKE ' . $like, $columns);
            if (ctype_digit($term)) {
                $parts[] = $ctx->column('id') . ' = ' . $ctx->param((int) $term, \Doctrine\DBAL\ParameterType::INTEGER);
            }
            $ctx->where('(' . implode(' OR ', $parts) . ')');
        }
    }

    private function columnsFor(string $field, ClassDefinition $class): array
    {
        if (SystemFields::has($field)) {
            return [SystemFields::column($field)];
        }
        $definition = $this->definition($class, $field);

        return $definition ? $this->fieldTypes->get($definition)->getQueryColumns($definition) : [];
    }

    private function qualified(string $field, string $column): string
    {
        $alias = SystemFields::has($field) ? SystemFields::alias($field) : 'o';

        return $alias . '.' . \Catlyn\Db\Helper::quoteIdentifier($this->db, $column);
    }

    private function applySort(QueryBuilder $qb, array $schema, array $config, ListingRequest $request, ClassDefinition $class): void
    {
        $field = $request->sortField ?? $config['grid']['defaultSort']['field'] ?? '@modificationDate';
        $direction = $request->sortField ? $request->sortDirection : ($config['grid']['defaultSort']['direction'] ?? 'desc');
        $direction = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';

        $info = $schema['systemFields'][$field] ?? $schema['fields'][$field] ?? null;
        if (!$info || empty($info['capabilities']['sortable'])) {
            $field = '@modificationDate';
        }
        $column = $this->columnsFor($field, $class)[0] ?? 'modificationDate';

        $qb->orderBy($this->qualified($field, $column), $direction)->addOrderBy('o.id', $direction);
    }

    private function hydrate(array $rows, array $fieldNames, ClassDefinition $class, string $locale): array
    {
        $items = [];
        $refs = ['asset' => [], 'object' => []];
        $userIds = [];

        foreach ($rows as $row) {
            $values = [];
            foreach ($fieldNames as $name) {
                if (SystemFields::has($name)) {
                    $values[$name] = $this->systemValue($name, $row[SystemFields::column($name)] ?? null);
                    if (($name === '@userModification' || $name === '@owner') && $values[$name]) {
                        $userIds[] = $values[$name];
                    }
                    continue;
                }
                $definition = $this->definition($class, $name);
                if (!$definition) {
                    continue;
                }
                $type = $this->fieldTypes->get($definition);
                $values[$name] = $type->toGridValue($row, $definition);
                foreach ($type->getReferences($values[$name], $definition) as $kind => $ids) {
                    array_push($refs[$kind], ...$ids);
                }
            }
            $items[] = [
                'id' => (int) $row['id'],
                'key' => $row['key'],
                'path' => $row['path'],
                'published' => (bool) $row['published'],
                'modificationDate' => (int) $row['modificationDate'],
                'values' => $values,
            ];
        }

        $map = $this->references->load($refs, $locale);
        $users = $this->loadUsers(array_unique($userIds));

        foreach ($items as &$item) {
            foreach ($item['values'] as $name => &$value) {
                if ($name === '@userModification' || $name === '@owner') {
                    $value = $value ? ($users[$value] ?? ['id' => $value, 'name' => '#' . $value]) : null;
                    continue;
                }
                if (SystemFields::has($name)) {
                    continue;
                }
                $definition = $this->definition($class, $name);
                $value = $this->fieldTypes->get($definition)->resolveReferences($value, $definition, $map);
            }
        }

        return $items;
    }

    private function systemValue(string $name, mixed $raw): mixed
    {
        return match ($name) {
            '@id', '@userModification', '@owner', '@completeness' => $raw === null ? null : (int) $raw,
            '@published' => (bool) $raw,
            '@creationDate', '@modificationDate' => $raw ? date(DATE_ATOM, (int) $raw) : null,
            default => $raw,
        };
    }

    /** @return array<int, array> */
    private function loadUsers(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $listing = new User\Listing();
        $listing->setCondition('id IN (' . implode(',', array_map('intval', $ids)) . ')');
        $out = [];
        foreach ($listing->getUsers() as $user) {
            $name = trim($user->getFirstname() . ' ' . $user->getLastname()) ?: $user->getName();
            $out[$user->getId()] = ['id' => $user->getId(), 'name' => $name];
        }

        return $out;
    }

    private function definition(ClassDefinition $class, string $field): ?ClassDefinition\Data
    {
        $definition = $class->getFieldDefinition($field);
        if (!$definition) {
            $localized = $class->getFieldDefinition('localizedfields');
            $definition = $localized instanceof ClassDefinition\Data\Localizedfields
                ? $localized->getFieldDefinition($field)
                : null;
        }

        return $definition;
    }

    private function locale(?string $requested): string
    {
        $valid = Tool::getValidLanguages();

        return $requested && in_array($requested, $valid, true) ? $requested : ($valid[0] ?? 'en');
    }

    private function view(array $schema, string $locale): string
    {
        $id = $schema['class']['id'];

        return $schema['class']['hasLocalizedFields'] ? "object_localized_{$id}_{$locale}" : "object_{$id}";
    }
}
