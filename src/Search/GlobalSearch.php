<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Search;

use Catlyn\Model\Asset;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\Document;
use Catlyn\Model\User;
use Doctrine\DBAL\Connection;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Query\ListingRequest;
use Vezo\CatlynWorkspaceBundle\Query\ProductSearchInterface;
use Vezo\CatlynWorkspaceBundle\Query\SystemFields;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

/**
 * Ctrl+K search: objects of every class through each class's own search fields,
 * plus asset and document names. Results respect the user's permissions.
 */
class GlobalSearch
{
    /** Classes searched per request, the ones with the most objects first. */
    private const MAX_CLASSES = 12;

    public function __construct(
        private Connection $db,
        private SchemaProvider $schemas,
        private ClassConfigProvider $configs,
        private ProductSearchInterface $objects,
        private array $globalSearch,
    ) {
    }

    public function search(User $user, string $query, ?string $locale = null): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return ['groups' => []];
        }
        $limit = (int) $this->globalSearch['per_group'];
        $groups = [];

        if ($user->isAllowed('objects')) {
            array_push($groups, ...$this->objectGroups($user, $query, $locale, $limit));
        }
        if ($this->globalSearch['assets'] && $user->isAllowed('assets')) {
            $groups[] = $this->assets($user, $query, $limit);
        }
        if ($this->globalSearch['documents'] && $user->isAllowed('documents')) {
            $groups[] = $this->documents($user, $query, $limit);
        }

        return ['groups' => array_values(array_filter($groups, static fn ($g) => $g['items']))];
    }

    private function objectGroups(User $user, string $query, ?string $locale, int $limit): array
    {
        $counts = $this->db->fetchAllKeyValue(
            "SELECT classId, COUNT(*) AS n FROM objects WHERE type IN ('object', 'variant') GROUP BY classId ORDER BY n DESC"
        );
        $groups = [];
        foreach (array_slice(array_keys($counts), 0, self::MAX_CLASSES) as $classId) {
            $class = ClassDefinition::getById((string) $classId);
            $schema = $class ? $this->schemas->get($class) : null;
            if (!$schema) {
                continue;
            }
            $config = $this->configs->get($schema);
            if (!$config['search']['global']) {
                continue;
            }
            $title = $config['grid']['titleField'];
            $identifier = $config['grid']['identifierField'];
            $result = $this->objects->search($schema, $config, new ListingRequest(
                pageSize: $limit,
                locale: $locale,
                fields: array_values(array_filter([$title, $identifier])),
                query: $query,
                userId: $user->getId(),
            ));
            $groups[] = [
                'kind' => 'objects',
                'class' => $schema['class']['name'],
                'title' => $schema['class']['title'],
                'total' => $result['total'],
                'items' => array_map(static fn (array $item) => [
                    'id' => $item['id'],
                    'title' => self::text($title ? $item['values'][$title] ?? null : null) ?? $item['key'],
                    'sub' => self::text($identifier && !SystemFields::has($identifier) ? $item['values'][$identifier] ?? null : null),
                    'path' => $item['path'] . $item['key'],
                ], $result['items']),
            ];
        }

        return $groups;
    }

    private function assets(User $user, string $query, int $limit): array
    {
        $ids = $this->ids('assets', "type <> 'folder' AND LOWER(filename) LIKE ?", $query, $limit);
        $items = [];
        foreach ($ids as $id) {
            $asset = Asset::getById($id);
            if ($asset && $asset->isAllowed('view', $user) && count($items) < $limit) {
                $items[] = ['id' => $id, 'title' => $asset->getFilename(), 'sub' => $asset->getType(), 'path' => $asset->getRealFullPath(), 'url' => $asset->getFullPath()];
            }
        }

        return ['kind' => 'assets', 'title' => 'Assets', 'total' => count($items), 'items' => $items];
    }

    private function documents(User $user, string $query, int $limit): array
    {
        $ids = $this->ids('documents', "type IN ('page', 'link', 'snippet', 'email', 'hardlink') AND LOWER(`key`) LIKE ?", $query, $limit);
        $items = [];
        foreach ($ids as $id) {
            $document = Document::getById($id);
            if ($document && $document->isAllowed('view', $user) && count($items) < $limit) {
                $title = $document instanceof Document\Page ? $document->getTitle() : null;
                $items[] = ['id' => $id, 'title' => $title ?: $document->getKey(), 'sub' => $document->getType(), 'path' => $document->getRealFullPath(), 'url' => $document->getFullPath()];
            }
        }

        return ['kind' => 'documents', 'title' => 'Documents', 'total' => count($items), 'items' => $items];
    }

    /** A few more ids than needed, since some may be filtered out by permissions. */
    private function ids(string $table, string $where, string $query, int $limit): array
    {
        $like = '%' . addcslashes(mb_strtolower($query), '\\%_') . '%';

        return array_map('intval', $this->db->fetchFirstColumn(
            "SELECT id FROM $table WHERE $where ORDER BY modificationDate DESC LIMIT " . ($limit * 3),
            [$like]
        ));
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
