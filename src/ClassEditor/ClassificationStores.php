<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Model\DataObject\Classificationstore\CollectionConfig;
use Catlyn\Model\DataObject\Classificationstore\CollectionGroupRelation;
use Catlyn\Model\DataObject\Classificationstore\GroupConfig;
use Catlyn\Model\DataObject\Classificationstore\KeyConfig;
use Catlyn\Model\DataObject\Classificationstore\KeyGroupRelation;
use Catlyn\Model\DataObject\Classificationstore\StoreConfig;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Classification stores: keys (one field definition each), groups of keys and
 * collections of groups. Lists are read in SQL for paging; changes go through
 * Catlyn's models so their caches and events stay right.
 */
final class ClassificationStores
{
    public const KEY_NAME = '/^[A-Za-z][A-Za-z0-9_]{0,189}$/';

    public function __construct(private Connection $db, private ClassValidator $validator, private TypeCatalogue $types, private UiTranslator $i18n)
    {
    }

    /** @return list<array{id: int, name: string, description: string, keys: int, groups: int, collections: int}> */
    public function stores(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT s.id, s.name, s.description,
                (SELECT COUNT(*) FROM classificationstore_keys k WHERE k.storeId = s.id AND k.enabled = 1) AS keys_,
                (SELECT COUNT(*) FROM classificationstore_groups g WHERE g.storeId = s.id) AS groups_,
                (SELECT COUNT(*) FROM classificationstore_collections c WHERE c.storeId = s.id) AS collections_
             FROM classificationstore_stores s ORDER BY s.name'
        );

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'description' => (string) $r['description'],
            'keys' => (int) $r['keys_'],
            'groups' => (int) $r['groups_'],
            'collections' => (int) $r['collections_'],
        ], $rows);
    }

    public function store(int $id): StoreConfig
    {
        return StoreConfig::getById($id) ?? throw new NotFoundHttpException('No such store.');
    }

    public function saveStore(?StoreConfig $store, string $name, string $description): StoreConfig
    {
        $name = trim($name);
        $other = $name === '' ? null : StoreConfig::getByName($name);
        if ($name === '') {
            throw new ValidationFailed(['name' => 'Enter a name.']);
        }
        if ($other && $other->getId() !== $store?->getId()) {
            throw new ValidationFailed(['name' => 'A store with this name exists.']);
        }
        $store ??= new StoreConfig();
        $store->setName($name);
        $store->setDescription($description);
        $store->save();

        return $store;
    }

    /**
     * Keys of a store, newest definitions included; disabled keys only on request.
     *
     * @return array{keys: list<array>, total: int}
     */
    public function keys(int $storeId, string $q, bool $disabled, int $offset, int $limit): array
    {
        $where = ['k.storeId = ?'];
        $params = [$storeId];
        if (!$disabled) {
            $where[] = 'k.enabled = 1';
        }
        if ($q !== '') {
            $where[] = '(LOWER(k.name) LIKE ? OR LOWER(k.title) LIKE ?)';
            $like = '%' . addcslashes(mb_strtolower($q), '\\%_') . '%';
            array_push($params, $like, $like);
        }
        $sql = ' FROM classificationstore_keys k WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchOne('SELECT COUNT(*)' . $sql, $params);
        $rows = $this->db->fetchAllAssociative(
            'SELECT k.id, k.name, k.title, k.description, k.type, k.enabled,
                (SELECT COUNT(*) FROM classificationstore_relations r WHERE r.keyId = k.id) AS groups_'
            . $sql . ' ORDER BY k.name LIMIT ' . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset),
            $params
        );

        return ['keys' => array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'title' => (string) $r['title'],
            'description' => (string) $r['description'],
            'type' => (string) $r['type'],
            'enabled' => (bool) $r['enabled'],
            'groups' => (int) $r['groups_'],
        ], $rows), 'total' => $total];
    }

    public function key(int $id): KeyConfig
    {
        return KeyConfig::getById($id, true) ?? throw new NotFoundHttpException('No such key.');
    }

    public function keyDocument(KeyConfig $key): array
    {
        $definition = json_decode($key->getDefinition() ?: '[]', true) ?: [];

        return [
            'id' => (int) $key->getId(),
            'storeId' => $key->getStoreId(),
            'name' => $key->getName(),
            'description' => (string) $key->getDescription(),
            'enabled' => $key->getEnabled(),
            'definition' => ['datatype' => 'data', 'fieldtype' => $key->getType() ?: 'input', 'name' => $key->getName()] + $definition,
            'groups' => array_map(static fn (array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $this->db->fetchAllAssociative(
                'SELECT g.id, g.name FROM classificationstore_relations r JOIN classificationstore_groups g ON g.id = r.groupId WHERE r.keyId = ? ORDER BY g.name',
                [$key->getId()]
            )),
            'values' => $this->values([(int) $key->getId()]),
        ];
    }

    public function createKey(int $storeId, string $name, string $type): KeyConfig
    {
        $this->store($storeId);
        if (!preg_match(self::KEY_NAME, $name)) {
            throw new ValidationFailed(['name' => 'Start with a letter; use letters, digits and underscores only.']);
        }
        if (KeyConfig::getByName($name, $storeId, true)) {
            throw new ValidationFailed(['name' => 'A key with this name exists in this store.']);
        }
        if (!$this->types->allows($type, 'classificationstore')) {
            throw new ValidationFailed(['type' => $this->i18n->trans('A classification store key cannot be of type "%type%".', ['%type%' => $type])]);
        }
        $definition = ['fieldtype' => $type, 'name' => $name, 'title' => $name, 'datatype' => 'data']
            + ($this->types->get($type)['defaults'] ?? []);
        $key = new KeyConfig();
        $key->setStoreId($storeId);
        $key->setName($name);
        $key->setType($type);
        $key->setEnabled(true);
        $key->setDefinition(json_encode($definition, JSON_THROW_ON_ERROR));
        $key->save();

        return $key;
    }

    /** Saves description, enabled and the field definition; the name stays, as in the classic admin. */
    public function saveKey(KeyConfig $key, array $data): KeyConfig
    {
        $definition = is_array($data['definition'] ?? null) ? $data['definition'] : [];
        $type = (string) ($definition['fieldtype'] ?? '');
        $definition = ['datatype' => 'data', 'fieldtype' => $type, 'name' => $key->getName()] + $definition;
        $definition['name'] = $key->getName();
        unset($definition['children'], $definition['childs']);
        $errors = $this->validator->layout(['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'key', 'children' => [$definition]], 'classificationstore');
        $errors = array_combine(array_map(static fn (string $k) => preg_replace('/^layout\.0/', 'definition', $k), array_keys($errors)), array_values($errors));
        if ($errors) {
            throw new ValidationFailed($errors);
        }
        $key->setDescription(trim((string) ($data['description'] ?? $key->getDescription())));
        $key->setEnabled((bool) ($data['enabled'] ?? $key->getEnabled()));
        $key->setType($type);
        $key->setDefinition(json_encode($definition, JSON_THROW_ON_ERROR));
        $key->save();

        return $key;
    }

    /** @return list<array{id: int, name: string, description: string, keys: int}> */
    public function groups(int $storeId): array
    {
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'description' => (string) $r['description'],
            'keys' => (int) $r['keys_'],
        ], $this->db->fetchAllAssociative(
            'SELECT g.id, g.name, g.description, (SELECT COUNT(*) FROM classificationstore_relations r WHERE r.groupId = g.id) AS keys_
             FROM classificationstore_groups g WHERE g.storeId = ? ORDER BY g.name',
            [$storeId]
        ));
    }

    public function group(int $id): GroupConfig
    {
        return GroupConfig::getById($id, true) ?? throw new NotFoundHttpException('No such group.');
    }

    public function groupDocument(GroupConfig $group): array
    {
        return [
            'id' => (int) $group->getId(),
            'storeId' => $group->getStoreId(),
            'name' => $group->getName(),
            'description' => (string) $group->getDescription(),
            'keys' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'title' => (string) $r['title'],
                'type' => (string) $r['type'],
                'mandatory' => (bool) $r['mandatory'],
            ], $this->db->fetchAllAssociative(
                'SELECT k.id, k.name, k.title, k.type, r.mandatory FROM classificationstore_relations r
                 JOIN classificationstore_keys k ON k.id = r.keyId WHERE r.groupId = ? ORDER BY r.sorter, k.name',
                [$group->getId()]
            )),
        ];
    }

    /**
     * Creates or saves a group; $keys replaces its keys, in order.
     *
     * @param list<array{id: int, mandatory?: bool}>|null $keys
     */
    public function saveGroup(int $storeId, ?GroupConfig $group, string $name, string $description, ?array $keys): GroupConfig
    {
        $name = trim($name);
        if ($name === '') {
            throw new ValidationFailed(['name' => 'Enter a name.']);
        }
        $other = GroupConfig::getByName($name, $storeId, true);
        if ($other && $other->getId() !== $group?->getId()) {
            throw new ValidationFailed(['name' => 'A group with this name exists in this store.']);
        }
        $ids = $keys === null ? [] : array_map(static fn (array $k) => (int) ($k['id'] ?? 0), $keys);
        if ($ids) {
            $found = array_map('intval', $this->db->fetchFirstColumn(
                'SELECT id FROM classificationstore_keys WHERE storeId = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                [$storeId, ...$ids]
            ));
            if (array_diff($ids, $found)) {
                throw new ValidationFailed(['keys' => 'Some keys do not belong to this store.']);
            }
        }

        $group ??= (static function () use ($storeId): GroupConfig {
            $g = new GroupConfig();
            $g->setStoreId($storeId);

            return $g;
        })();
        $group->setName($name);
        $group->setDescription($description);
        $group->save();

        if ($keys !== null) {
            $this->db->delete('classificationstore_relations', ['groupId' => $group->getId()]);
            foreach (array_values($keys) as $i => $k) {
                $relation = KeyGroupRelation::create();
                $relation->setGroupId((int) $group->getId());
                $relation->setKeyId((int) $k['id']);
                $relation->setSorter($i);
                $relation->setMandatory((bool) ($k['mandatory'] ?? false));
                $relation->save();
            }
        }

        return $group;
    }

    /** Relations go with the group, by the table's cascade. */
    public function deleteGroup(GroupConfig $group): void
    {
        $group->delete();
    }

    /** @return list<array{id: int, name: string, description: string, groups: int}> */
    public function collections(int $storeId): array
    {
        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'description' => (string) $r['description'],
            'groups' => (int) $r['groups_'],
        ], $this->db->fetchAllAssociative(
            'SELECT c.id, c.name, c.description, (SELECT COUNT(*) FROM classificationstore_collectionrelations r WHERE r.colId = c.id) AS groups_
             FROM classificationstore_collections c WHERE c.storeId = ? ORDER BY c.name',
            [$storeId]
        ));
    }

    public function collection(int $id): CollectionConfig
    {
        return CollectionConfig::getById($id, true) ?? throw new NotFoundHttpException('No such collection.');
    }

    public function collectionDocument(CollectionConfig $collection): array
    {
        return [
            'id' => (int) $collection->getId(),
            'storeId' => $collection->getStoreId(),
            'name' => $collection->getName(),
            'description' => (string) $collection->getDescription(),
            'groups' => array_map(static fn (array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $this->db->fetchAllAssociative(
                'SELECT g.id, g.name FROM classificationstore_collectionrelations r
                 JOIN classificationstore_groups g ON g.id = r.groupId WHERE r.colId = ? ORDER BY r.sorter, g.name',
                [$collection->getId()]
            )),
        ];
    }

    /** @param list<int>|null $groups replaces the collection's groups, in order */
    public function saveCollection(int $storeId, ?CollectionConfig $collection, string $name, string $description, ?array $groups): CollectionConfig
    {
        $name = trim($name);
        if ($name === '') {
            throw new ValidationFailed(['name' => 'Enter a name.']);
        }
        $other = CollectionConfig::getByName($name, $storeId, true);
        if ($other && $other->getId() !== $collection?->getId()) {
            throw new ValidationFailed(['name' => 'A collection with this name exists in this store.']);
        }
        $ids = array_map('intval', $groups ?? []);
        if ($ids) {
            $found = array_map('intval', $this->db->fetchFirstColumn(
                'SELECT id FROM classificationstore_groups WHERE storeId = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                [$storeId, ...$ids]
            ));
            if (array_diff($ids, $found)) {
                throw new ValidationFailed(['groups' => 'Some groups do not belong to this store.']);
            }
        }

        $collection ??= (static function () use ($storeId): CollectionConfig {
            $c = new CollectionConfig();
            $c->setStoreId($storeId);

            return $c;
        })();
        $collection->setName($name);
        $collection->setDescription($description);
        $collection->save();

        if ($groups !== null) {
            $this->db->delete('classificationstore_collectionrelations', ['colId' => $collection->getId()]);
            foreach (array_values(array_unique($ids)) as $i => $groupId) {
                $relation = CollectionGroupRelation::create();
                $relation->setColId((int) $collection->getId());
                $relation->setGroupId($groupId);
                $relation->setSorter($i);
                $relation->save();
            }
        }

        return $collection;
    }

    public function deleteCollection(CollectionConfig $collection): void
    {
        $this->db->delete('classificationstore_collectionrelations', ['colId' => $collection->getId()]);
        $collection->delete();
    }

    /**
     * Removes a key, its place in groups and every value objects hold for it.
     * The key's name confirms the data loss.
     *
     * @return int the values removed
     */
    public function deleteKey(KeyConfig $key, string $confirm): int
    {
        if ($confirm !== $key->getName()) {
            throw new ValidationFailed(['confirm' => 'Type the key name to confirm.']);
        }

        return $this->db->transactional(function () use ($key): int {
            $removed = $this->dropValues([(int) $key->getId()]);
            $key->delete();

            return $removed;
        });
    }

    /**
     * Removes a store with its keys, groups, collections and values. Refused while a
     * class, brick or field collection still has a field on it.
     */
    public function deleteStore(StoreConfig $store, string $confirm): void
    {
        $users = $this->fieldsOn((int) $store->getId());
        if ($users) {
            throw new ValidationFailed(['_' => $this->i18n->trans('Still used by %fields%. Remove those fields first.', ['%fields%' => implode(', ', $users)])]);
        }
        if ($confirm !== $store->getName()) {
            throw new ValidationFailed(['confirm' => 'Type the store name to confirm.']);
        }
        $id = (int) $store->getId();
        $this->db->transactional(function () use ($store, $id): void {
            $keys = array_map('intval', $this->db->fetchFirstColumn('SELECT id FROM classificationstore_keys WHERE storeId = ?', [$id]));
            $this->dropValues($keys);
            $this->db->executeStatement('DELETE r FROM classificationstore_collectionrelations r JOIN classificationstore_collections c ON c.id = r.colId WHERE c.storeId = ?', [$id]);
            foreach (['classificationstore_collections', 'classificationstore_groups', 'classificationstore_keys'] as $table) {
                $this->db->delete($table, ['storeId' => $id]);
            }
            $store->delete();
        });
    }

    /**
     * Fields that hold the store, as Class.field.
     *
     * @return list<string>
     */
    public function fieldsOn(int $storeId): array
    {
        $owners = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $owners[(string) $class->getName()] = $class->getFieldDefinitions();
        }
        foreach ((new Objectbrick\Definition\Listing())->load() as $brick) {
            $owners[(string) $brick->getKey()] = $brick->getFieldDefinitions();
        }
        foreach ((new Fieldcollection\Definition\Listing())->load() as $collection) {
            $owners[(string) $collection->getKey()] = $collection->getFieldDefinitions();
        }
        $found = [];
        foreach ($owners as $owner => $fields) {
            foreach ($fields as $field) {
                if ($field instanceof ClassDefinition\Data\Classificationstore && $field->getStoreId() === $storeId) {
                    $found[] = $owner . '.' . $field->getName();
                }
            }
        }

        return $found;
    }

    /** @param list<int> $keys */
    private function values(array $keys): int
    {
        $n = 0;
        foreach ($keys ? $this->valueTables() : [] as $table) {
            $n += (int) $this->db->fetchOne("SELECT COUNT(*) FROM `$table` WHERE keyId IN (?)", [$keys], [ArrayParameterType::INTEGER]);
        }

        return $n;
    }

    /** @param list<int> $keys */
    private function dropValues(array $keys): int
    {
        $n = 0;
        foreach ($keys ? $this->valueTables() : [] as $table) {
            $n += (int) $this->db->executeStatement("DELETE FROM `$table` WHERE keyId IN (?)", [$keys], [ArrayParameterType::INTEGER]);
        }

        return $n;
    }

    /** @return list<string> */
    private function valueTables(): array
    {
        return array_values(array_filter(
            $this->db->fetchFirstColumn("SHOW TABLES LIKE 'object\\_classificationstore\\_data\\_%'"),
            static fn ($t) => (bool) preg_match('/^object_classificationstore_data_\w+$/', (string) $t)
        ));
    }
}
