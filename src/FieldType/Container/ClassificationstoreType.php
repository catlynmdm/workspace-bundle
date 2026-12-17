<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Classificationstore;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\FieldType\NestedFilterInterface;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceMap;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/**
 * Classification store: active groups, each with typed keys. Which keys exist depends on
 * the object's groups, so key schemas travel with the value instead of the class schema.
 * Value: {groups: [{id, name, title, keys: [{id, field, value}]}], available: [{id, name, title}]}
 * Edit:  {groups: [{id, values: {keyId: value}}]} or the read shape with keys[].value;
 *        groups left out are deactivated.
 */
class ClassificationstoreType extends AbstractContainerType implements NestedFilterInterface
{
    private const MAX_GROUPS = 500;

    public function getTypes(): array
    {
        return ['classificationstore'];
    }

    public function describeContainer(Data $definition, FieldDescriber $describer, string $prefix): array
    {
        return [
            'storeId' => $definition instanceof Data\Classificationstore ? $definition->getStoreId() : null,
            'localizedStore' => $definition instanceof Data\Classificationstore && $definition->isLocalized(),
        ];
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $store = $this->store($object, $definition, $locale);
        $language = $this->language($definition, $locale);

        $groups = [];
        foreach (array_keys(array_filter($store->getActiveGroups())) as $groupId) {
            $group = Classificationstore\GroupConfig::getById((int) $groupId);
            if ($group) {
                $groups[] = $this->group($definition, $group, $language, $store, $object);
            }
        }

        $available = array_map(
            static fn (Classificationstore\GroupConfig $g) => ['id' => $g->getId(), 'name' => $g->getName(), 'title' => $g->getDescription() ?: $g->getName()],
            array_values($this->availableGroups($definition))
        );

        return ['groups' => $groups, 'available' => $available];
    }

    /** One group with empty key values, for a group the user adds in the editor. */
    public function describeGroup(Data $definition, int $groupId, ?string $locale): ?array
    {
        $group = $this->availableGroups($definition)[$groupId] ?? null;

        return $group ? $this->group($definition, $group, $this->language($definition, $locale), null, null) : null;
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $store = $this->store($object, $definition, $locale);
        $language = $this->language($definition, $locale);
        $available = $this->availableGroups($definition);

        $active = [];
        foreach (array_filter(is_array($value) ? (array) ($value['groups'] ?? []) : [], 'is_array') as $submitted) {
            $groupId = (int) ($submitted['id'] ?? 0);
            $group = $available[$groupId] ?? null;
            if (!$group) {
                throw new \InvalidArgumentException($this->text('Group %group% is not allowed here.', ['%group%' => $groupId]));
            }
            $active[$groupId] = true;
            $relations = $this->relations($group);
            $values = $submitted['values'] ?? array_column(array_filter((array) ($submitted['keys'] ?? []), 'is_array'), 'value', 'id');
            foreach (is_array($values) ? $values : [] as $keyId => $keyValue) {
                $relation = $relations[(int) $keyId] ?? null;
                $fd = $relation ? Classificationstore\Service::getFieldDefinitionFromKeyConfig($relation) : null;
                if (!$fd || !$this->registry->isSupported($fd) || $fd->getNoteditable()) {
                    continue;
                }
                $type = $this->registry->get($fd);
                self::within(
                    new ClassificationKey($store, $groupId, (int) $keyId),
                    fn () => $type->setDetailValue($object, $fd, $keyValue, $language)
                );
            }
        }
        $store->setActiveGroups($active);
        $this->write($object, $definition, $store, $locale);
    }

    /** Every key of the allowed groups, once, under "field.keyId". */
    public function filterFields(Data $definition, FieldDescriber $describer): array
    {
        $group = $definition->getTitle() ?: $definition->getName();
        $localized = $definition instanceof Data\Classificationstore && $definition->isLocalized();
        $out = [];
        foreach ($this->availableGroups($definition) as $config) {
            foreach ($this->relations($config) as $keyId => $relation) {
                $path = $definition->getName() . '.' . $keyId;
                $fd = isset($out[$path]) ? null : Classificationstore\Service::getFieldDefinitionFromKeyConfig($relation);
                if ($fd && ($field = $this->filterField($fd, $localized, $path, $group, $describer))) {
                    $out[$path] = $field;
                }
            }
        }

        return $out;
    }

    /**
     * All keys share one data table with a string value column, so the inner type's columns are
     * mapped onto it: cast for numbers and dates, comma-wrapped for multiselects. Only keys in
     * active groups count.
     */
    public function buildNestedFilter(FilterContext $ctx, Data $definition, string $path, string $widget, array $filter, int|string $classId, string $locale): ?string
    {
        $keyId = ctype_digit($path) ? (int) $path : 0;
        $fd = null;
        foreach ($this->availableGroups($definition) as $config) {
            if ($relation = $this->relations($config)[$keyId] ?? null) {
                $fd = Classificationstore\Service::getFieldDefinitionFromKeyConfig($relation);
                break;
            }
        }
        if (!$fd) {
            return null;
        }

        $a = FilterContext::alias();
        $numeric = in_array($fd->getFieldtype(), ['numeric', 'slider', 'date', 'datetime', 'quantityValue'], true);
        $multi = in_array($fd->getFieldtype(), ['multiselect', 'countrymultiselect', 'languagemultiselect'], true);
        $columns = static fn (string $name): string => match (true) {
            str_ends_with($name, '__unit') => "$a.value2",
            $numeric => "CAST($a.value AS DECIMAL(65,10))",
            $multi => "CONCAT(',', $a.value, ',')",
            default => "$a.value",
        };
        $condition = $this->innerCondition($ctx, $fd, $a, $widget, $filter, $columns);
        if ($condition === null) {
            return null;
        }

        $data = $ctx->quote("object_classificationstore_data_{$classId}");
        $groups = $ctx->quote("object_classificationstore_groups_{$classId}");
        $g = FilterContext::alias();
        $languages = $this->language($definition, $locale) === 'default' ? ['default'] : [$locale, 'default'];

        return "EXISTS (SELECT 1 FROM $data $a JOIN $groups $g ON $g.id = $a.id AND $g.groupId = $a.groupId AND $g.fieldname = $a.fieldname"
            . " WHERE $a.id = o.id AND $a.fieldname = " . $ctx->param($definition->getName())
            . " AND $a.keyId = " . $ctx->param($keyId, \Doctrine\DBAL\ParameterType::INTEGER)
            . " AND $a.language IN (" . $ctx->listParam($languages) . ") AND $condition)";
    }

    // keys hold scalar-like values only, so there is nothing to batch-load
    public function getReferences(mixed $value, Data $definition): array
    {
        return [];
    }

    public function resolveReferences(mixed $value, Data $definition, ReferenceMap $references): mixed
    {
        return $value;
    }

    protected function definitionsFor(Data $definition, ?string $type): array
    {
        return [];
    }

    private function group(Data $definition, Classificationstore\GroupConfig $group, string $language, ?Classificationstore $store, ?Concrete $object): array
    {
        $describer = new FieldDescriber($this->registry);
        $groupId = (int) $group->getId();
        $keys = [];
        foreach ($this->relations($group) as $keyId => $relation) {
            $fd = Classificationstore\Service::getFieldDefinitionFromKeyConfig($relation);
            if (!$fd || !$this->registry->isSupported($fd)) {
                continue;
            }
            $field = $describer->field($fd, $language !== 'default', $definition->getName() . '.' . $groupId . '.');
            $field['mandatory'] = $relation->isMandatory();
            $value = null;
            if ($store && $object) {
                $value = self::within(
                    new ClassificationKey($store, $groupId, $keyId),
                    fn () => $this->registry->get($fd)->getDetailValue($object, $fd, $language)
                );
            }
            $keys[] = ['id' => $keyId, 'field' => $field, 'value' => $value];
        }

        return ['id' => $groupId, 'name' => $group->getName(), 'title' => $group->getDescription() ?: $group->getName(), 'keys' => $keys];
    }

    private function store(Concrete $object, Data $definition, ?string $locale): Classificationstore
    {
        $store = $this->read($object, $definition, $locale);
        if (!$store instanceof Classificationstore) {
            $store = new Classificationstore();
            $store->setObject($object);
            $store->setFieldname($definition->getName());
        }

        return $store;
    }

    private function language(Data $definition, ?string $locale): string
    {
        return $definition instanceof Data\Classificationstore && $definition->isLocalized() && $locale ? $locale : 'default';
    }

    /** @return array<int, Classificationstore\KeyGroupRelation> keyed by key id, in sort order */
    private function relations(Classificationstore\GroupConfig $group): array
    {
        $relations = $group->getRelations();
        usort($relations, static fn ($a, $b) => $a->getSorter() <=> $b->getSorter());
        $out = [];
        foreach ($relations as $relation) {
            $out[$relation->getKeyId()] = $relation;
        }

        return $out;
    }

    /** @return array<int, Classificationstore\GroupConfig> groups of the store this field may use */
    private function availableGroups(Data $definition): array
    {
        if (!$definition instanceof Data\Classificationstore) {
            return [];
        }
        $listing = new Classificationstore\GroupConfig\Listing();
        $listing->setCondition('storeId = ?', [$definition->getStoreId()]);
        $listing->setOrderKey('name');
        $listing->setLimit(self::MAX_GROUPS);
        try {
            $allowed = array_map('intval', $definition->getAllowedGroupIds());
        } catch (\Error) {
            // definitions saved without the setting leave the property uninitialised
            $allowed = [];
        }

        $out = [];
        foreach ($listing->getList() as $group) {
            if (!$allowed || in_array($group->getId(), $allowed, true)) {
                $out[$group->getId()] = $group;
            }
        }

        return $out;
    }
}
