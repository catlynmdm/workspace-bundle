<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Asset;

use Catlyn\Model\Asset;
use Catlyn\Model\Element\Tag;
use Catlyn\Model\Metadata\Predefined;
use Catlyn\Model\User;
use Catlyn\Model\Version;
use Catlyn\Tool;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Vezo\CatlynWorkspaceBundle\FieldType\AssetPresenter;

/**
 * Reads the asset library: folders, filtered asset pages and one asset in full.
 * Workspace rights are applied in SQL, the way Catlyn decides them for one asset,
 * so page sizes and totals are right for every user.
 */
final class AssetLibrary
{
    public const TILE_THUMBNAIL = 'catlyn_workspace_tile';

    /** Asset types Catlyn knows, for the type filter. */
    public const TYPES = ['image', 'video', 'audio', 'document', 'text', 'archive', 'unknown'];

    /** Metadata offered when no predefined definitions exist; the names the classic admin uses. */
    public const METADATA = ['title', 'alt', 'copyright'];

    /** Metadata types the library edits; text is per language, the others hold one value. */
    public const EDITABLE = ['input', 'textarea', 'checkbox', 'date', 'select'];

    private const LOCALIZED = ['input', 'textarea'];

    private const SORTS = ['name' => 'a.filename', 'date' => 'a.modificationDate', 'type' => 'a.type'];

    public function __construct(private Connection $db, private AssetStorage $storage)
    {
    }

    /** @return list<array{id: int, name: string, path: string, hasChildren: bool}> */
    public function folders(User $user, Asset\Folder $parent): array
    {
        [$rights, $params] = $this->rights($user, 'list');
        $rows = $this->db->fetchAllAssociative(
            "SELECT a.id, a.filename, CONCAT(a.path, a.filename) AS full,
                EXISTS(SELECT 1 FROM assets c WHERE c.parentId = a.id AND c.type = 'folder') AS sub
             FROM assets a WHERE a.parentId = ? AND a.type = 'folder' AND $rights ORDER BY a.filename",
            [$parent->getId(), ...$params],
        );

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => (string) $r['filename'],
            'path' => (string) $r['full'],
            'hasChildren' => (bool) $r['sub'],
        ], $rows);
    }

    /**
     * One page of the assets in a folder, or below it with $deep.
     *
     * @return array{assets: list<array>, total: int}
     */
    public function page(User $user, Asset\Folder $folder, bool $deep, string $q, ?string $type, int $offset, int $limit, string $sort, bool $desc): array
    {
        [$rights, $params] = $this->rights($user, 'view');
        $where = ["a.type <> 'folder'", $rights];
        if ($deep) {
            $base = $folder->getId() === 1 ? '/' : $folder->getRealFullPath() . '/';
            $where[] = 'a.path LIKE ?';
            $params[] = addcslashes($base, '\\%_') . '%';
        } else {
            $where[] = 'a.parentId = ?';
            $params[] = $folder->getId();
        }
        if ($q !== '') {
            $where[] = 'LOWER(a.filename) LIKE ?';
            $params[] = '%' . addcslashes(mb_strtolower($q), '\\%_') . '%';
        }
        if ($type !== null && in_array($type, self::TYPES, true)) {
            $where[] = 'a.type = ?';
            $params[] = $type;
        }
        $sql = ' FROM assets a WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchOne('SELECT COUNT(*)' . $sql, $params);
        $order = (self::SORTS[$sort] ?? self::SORTS['name']) . ($desc ? ' DESC' : ' ASC') . ', a.id';
        $ids = $this->db->fetchFirstColumn('SELECT a.id' . $sql . " ORDER BY $order LIMIT " . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset), $params);

        // assets and what their tiles read come in a few queries for the page, not a few per asset
        Asset::warmRuntimeCache($ids);
        $loaded = array_values(array_filter(array_map(static fn ($id) => Asset::getById((int) $id), $ids)));
        Asset::preloadCustomSettings($loaded);
        Asset\Dao::preloadThumbnailCache(array_map(static fn (Asset $a) => (int) $a->getId(), $loaded));

        return ['assets' => array_map(self::tile(...), $loaded), 'total' => $total];
    }

    /** An asset in full, for the detail drawer. */
    public function detail(User $user, Asset $asset): array
    {
        $out = self::tile($asset) + [
            'preview' => $asset instanceof Asset\Image ? $asset->getThumbnail(AssetPresenter::DETAIL_THUMBNAIL)->getPath(['deferredAllowed' => true]) : null,
            'creationDate' => $asset->getCreationDate(),
            'parentId' => $asset->getParentId(),
            'folder' => $asset->getParent()?->getRealFullPath() ?? '/',
            'versionCount' => $asset->getVersionCount(),
            'publicUrl' => $asset->getFrontendFullPath(),
            'storage' => $this->storage->kind(),
            'metadata' => $this->metadata($asset),
            'embedded' => $this->embedded($asset),
            'tags' => $this->tags($asset),
            'thumbnails' => $this->thumbnails($asset),
            'versions' => $this->versions($asset),
            'usage' => $this->usage($user, $asset),
            'permissions' => [
                'rename' => $asset->isAllowed('rename', $user),
                'move' => $asset->isAllowed('settings', $user),
                'edit' => $asset->isAllowed('publish', $user),
                'delete' => $asset->isAllowed('delete', $user),
            ],
        ];
        if ($asset instanceof Asset\Image) {
            $out['dimensions'] = ['width' => $asset->getWidth(), 'height' => $asset->getHeight()];
        }

        return $out;
    }

    public static function tile(Asset $asset): array
    {
        $out = AssetPresenter::present($asset, AssetPresenter::GRID_THUMBNAIL);
        if ($asset instanceof Asset\Image) {
            $out['thumbnail'] = $asset->getThumbnail(self::TILE_THUMBNAIL)->getPath(['deferredAllowed' => true]);
        }
        $out['modificationDate'] = $asset->getModificationDate();
        $out['size'] = (int) $asset->getFileSize();
        $out['extension'] = strtolower(pathinfo((string) $asset->getFilename(), PATHINFO_EXTENSION));

        return $out;
    }

    /**
     * Metadata fields for the drawer: the predefined definitions for this asset type (or
     * title, alt and copyright when there are none), then any other entries the asset has.
     * Text fields carry a value per language plus '' for all languages.
     *
     * @return list<array{name: string, type: string, editable: bool, localized: bool, group: ?string, description: ?string, options: list<string>, values: array<string, mixed>}>
     */
    public function metadata(Asset $asset): array
    {
        $fields = [];
        $definitions = Predefined\Listing::getByTargetType('asset', [$asset->getType()]) ?? [];
        foreach ($definitions as $definition) {
            $name = (string) $definition->getName();
            $fields[$name] ??= $this->field($name, (string) $definition->getType(), $definition->getGroup(), $definition->getDescription(), (string) $definition->getConfig());
        }
        if (!$definitions) {
            foreach (self::METADATA as $name) {
                $fields[$name] = $this->field($name, 'input');
            }
        }
        $raw = $asset->getMetadata(null, null, false, true) ?? [];
        foreach ($raw as $entry) {
            $name = (string) ($entry['name'] ?? '');
            if ($name !== '') {
                $fields[$name] ??= $this->field($name, (string) ($entry['type'] ?? 'input'));
            }
        }
        foreach ($raw as $entry) {
            $name = (string) ($entry['name'] ?? '');
            if (!isset($fields[$name])) {
                continue;
            }
            $language = $fields[$name]['localized'] ? (string) ($entry['language'] ?? '') : '';
            $fields[$name]['values'][$language] = $this->display($fields[$name]['type'], $entry['data'] ?? null);
        }

        return array_values($fields);
    }

    /**
     * Sets metadata from {name: {language: value}}; '' is "all languages". Names left out
     * stay as they are, an empty value removes the entry.
     *
     * @param array<string, array<string, mixed>> $values
     *
     * @throws \Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed
     */
    public function setMetadata(Asset $asset, array $values): void
    {
        $fields = array_column($this->metadata($asset), null, 'name');
        $locales = ['', ...Tool::getValidLanguages()];
        $errors = [];
        $raw = $asset->getMetadata(null, null, false, true) ?? [];
        foreach ($values as $name => $byLanguage) {
            $name = (string) $name;
            $field = $fields[$name] ?? $this->field($name, 'input');
            if (!$field['editable'] || !is_array($byLanguage)) {
                $errors["metadata.$name"] = 'This metadata cannot be edited here.';
                continue;
            }
            foreach ($byLanguage as $language => $value) {
                $language = $field['localized'] ? (string) $language : '';
                if (!in_array($language, $locales, true)) {
                    $errors["metadata.$name"] = "Unknown language $language.";
                    continue;
                }
                try {
                    $data = $this->stored($field, $value);
                } catch (\InvalidArgumentException $e) {
                    $errors["metadata.$name"] = $e->getMessage();
                    continue;
                }
                $raw = array_values(array_filter($raw, static fn (array $m) => ($m['name'] ?? null) !== $name || (string) ($m['language'] ?? '') !== $language));
                if ($data !== null) {
                    $raw[] = ['name' => $name, 'type' => $field['type'], 'data' => $data, 'language' => $language];
                }
            }
        }
        if ($errors) {
            throw new \Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed($errors);
        }
        $asset->setMetadataRaw($raw);
    }

    /** EXIF, IPTC and other embedded data, as read on upload; read only. */
    public function embedded(Asset $asset): array
    {
        $data = method_exists($asset, 'getEmbeddedMetaData') ? $asset->getEmbeddedMetaData(false) : [];
        $out = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value) && count($out) < 250) {
                $out[(string) $key] = (string) $value;
            }
        }
        ksort($out, SORT_NATURAL | SORT_FLAG_CASE);

        return $out;
    }

    /** @return list<array{id: int, name: string, path: string}> */
    public function tags(Asset $asset): array
    {
        return array_map(self::tag(...), array_values(Tag::getTagsForElement('asset', (int) $asset->getId())));
    }

    /** @return list<array{id: int, name: string, path: string}> */
    public function allTags(): array
    {
        $out = array_map(self::tag(...), (new Tag\Listing())->load());
        usort($out, static fn ($a, $b) => strnatcasecmp($a['path'], $b['path']));

        return $out;
    }

    public static function tag(Tag $tag): array
    {
        return ['id' => (int) $tag->getId(), 'name' => $tag->getName(), 'path' => ltrim($tag->getNamePath(), '/')];
    }

    /** The configured image thumbnails, each with a link to its file for this image. */
    public function thumbnails(Asset $asset): array
    {
        if (!$asset instanceof Asset\Image) {
            return [];
        }
        $out = [];
        foreach ((new Asset\Image\Thumbnail\Config\Listing())->load() as $config) {
            if (str_starts_with($config->getName(), 'catlyn_workspace')) {
                continue;
            }
            $out[] = [
                'name' => $config->getName(),
                'description' => $config->getDescription() ?: null,
                'group' => $config->getGroup() ?: null,
                'url' => $asset->getThumbnail($config)->getPath(['deferredAllowed' => true]),
            ];
        }
        usort($out, static fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $out;
    }

    /** @return list<array{id: int, date: int, user: ?string, note: ?string, public: bool}> */
    public function versions(Asset $asset): array
    {
        $listing = new Version\Listing();
        $listing->setCondition('cid = ? AND ctype = ?', [$asset->getId(), 'asset']);
        $listing->setOrderKey('id')->setOrder('DESC')->setLimit(50);
        $names = [];
        $out = [];
        foreach ($listing->load() as $version) {
            $uid = (int) $version->getUserId();
            if ($uid && !array_key_exists($uid, $names)) {
                $user = User::getById($uid);
                $names[$uid] = $user ? (trim($user->getFirstname() . ' ' . $user->getLastname()) ?: $user->getName()) : '#' . $uid;
            }
            $out[] = [
                'id' => (int) $version->getId(),
                'date' => (int) $version->getDate(),
                'user' => $uid ? $names[$uid] : null,
                'note' => $version->getNote() ?: null,
                'public' => (bool) $version->getPublic(),
            ];
        }

        return $out;
    }

    /** Assets the user may see whose file has this MD5, for the duplicate warning on upload. */
    public function duplicates(User $user, string $md5): array
    {
        [$rights, $params] = $this->rights($user, 'view');
        $ids = $this->db->fetchFirstColumn(
            "SELECT a.id FROM assets a WHERE a.type <> 'folder' AND a.customSettings LIKE ? AND $rights LIMIT 5",
            ['%s:8:"checksum";s:32:"' . $md5 . '"%', ...$params],
        );

        return array_values(array_filter(array_map(static fn ($id) => ($a = Asset::getById((int) $id)) ? self::tile($a) + ['path' => $a->getRealFullPath()] : null, $ids)));
    }

    public function storage(): string
    {
        return $this->storage->kind();
    }

    private function field(string $name, string $type, ?string $group = null, ?string $description = null, string $config = ''): array
    {
        return [
            'name' => $name,
            'type' => $type,
            'editable' => in_array($type, self::EDITABLE, true),
            'localized' => in_array($type, self::LOCALIZED, true),
            'group' => $group ?: null,
            'description' => $description ?: null,
            'options' => $type === 'select' ? array_values(array_filter(array_map('trim', explode(',', $config)), static fn (string $o) => $o !== '')) : [],
            'values' => [],
        ];
    }

    private function display(string $type, mixed $data): mixed
    {
        return match (true) {
            $type === 'checkbox' => (bool) $data,
            $type === 'date' => $data ? date('Y-m-d', (int) $data) : null,
            $data instanceof \Catlyn\Model\Element\ElementInterface => $data->getRealFullPath(),
            is_scalar($data) => (string) $data,
            default => null,
        };
    }

    /** The value to store for a field, or null to remove it. */
    private function stored(array $field, mixed $value): mixed
    {
        if ($value === null || $value === '' || $value === false && $field['type'] !== 'checkbox') {
            return null;
        }

        return match ($field['type']) {
            'checkbox' => $value ? true : null,
            'date' => ($ts = strtotime((string) $value)) !== false ? $ts : throw new \InvalidArgumentException('Use a date like 2026-12-31.'),
            'select' => in_array((string) $value, $field['options'], true) ? (string) $value : throw new \InvalidArgumentException('Pick one of the listed options.'),
            default => trim((string) $value) === '' ? null : trim((string) $value),
        };
    }

    /** Elements that use the asset; objects carry their class for a link. */
    public function usage(User $user, Asset $asset): array
    {
        $rows = $asset->getDependencies()->getRequiredByWithPath(0, 50, 'path', 'ASC');
        $classes = [];
        $objectIds = array_map(static fn (array $r) => (int) $r['id'], array_filter($rows, static fn (array $r) => $r['type'] === 'object'));
        if ($objectIds) {
            $classes = $this->db->fetchAllKeyValue('SELECT id, className FROM objects WHERE id IN (?)', [$objectIds], [ArrayParameterType::INTEGER]);
        }

        return [
            'total' => $asset->getDependencies()->getRequiredByTotalCount(),
            'items' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'],
                'type' => (string) $r['type'],
                'path' => (string) $r['path'],
                'className' => $classes[(int) $r['id']] ?? null,
            ], $rows),
        ];
    }

    /**
     * SQL that keeps the assets a user may see: admins see all, others need a workspace
     * entry on the asset or above it with the right set; the longest path wins.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function rights(User $user, string $right): array
    {
        if ($user->isAdmin()) {
            return ['1 = 1', []];
        }
        $ids = array_map('intval', [$user->getId(), ...$user->getRoles()]);
        $full = 'CONCAT(a.path, a.filename)';
        $in = implode(',', array_fill(0, count($ids), '?'));
        // 'list' shows a folder in the tree; 'view' opens the asset
        $column = $right === 'list' ? '`list`' : '`view`';

        return [
            "COALESCE((SELECT w.$column FROM users_workspaces_asset w WHERE w.userId IN ($in)"
            . " AND (w.cpath = '/' OR w.cpath = $full OR LEFT($full, CHAR_LENGTH(w.cpath) + 1) = CONCAT(w.cpath, '/'))"
            . ' ORDER BY CHAR_LENGTH(w.cpath) DESC, w.userId = ? DESC LIMIT 1), 0) = 1',
            [...$ids, $user->getId()],
        ];
    }
}
