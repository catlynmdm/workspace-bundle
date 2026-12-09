<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Completeness;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;

/**
 * Required fields per class, channel and locale. Locale "*" is the rule for
 * every locale of the channel that has no rule of its own.
 */
class RuleRepository
{
    public const ALL_LOCALES = '*';
    private const TABLE = 'catlyn_workspace_completeness_rule';

    private array $cache = [];

    public function __construct(private Connection $db)
    {
    }

    /** @return list<array{channel: string, locale: string, fields: list<array{field: string, weight: int}>}> */
    public function forClass(string $classId): array
    {
        if (!isset($this->cache[$classId])) {
            try {
                $rows = $this->db->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' WHERE class_id = ? ORDER BY channel, locale', [$classId]);
            } catch (TableNotFoundException) {
                // bundle enabled but not migrated yet: nothing is required
                $rows = [];
            }
            $this->cache[$classId] = array_map(
                static fn (array $r) => ['channel' => $r['channel'], 'locale' => $r['locale'], 'fields' => json_decode($r['fields'], true) ?: []],
                $rows
            );
        }

        return $this->cache[$classId];
    }

    /** The rule that applies, or null when nothing is required. */
    public function find(string $classId, string $channel, string $locale): ?array
    {
        $fallback = null;
        foreach ($this->forClass($classId) as $rule) {
            if ($rule['channel'] !== $channel) {
                continue;
            }
            if ($rule['locale'] === $locale) {
                return $rule;
            }
            if ($rule['locale'] === self::ALL_LOCALES) {
                $fallback = $rule;
            }
        }

        return $fallback;
    }

    /**
     * Every class's rules, read past the cache.
     *
     * @return array<string, list<array{channel: string, locale: string, fields: list<array{field: string, weight: int}>}>>
     */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' ORDER BY class_id, channel, locale') as $r) {
            $out[(string) $r['class_id']][] = ['channel' => $r['channel'], 'locale' => $r['locale'], 'fields' => json_decode($r['fields'], true) ?: []];
        }

        return $out;
    }

    /** Forgets what was read, after a rolled-back transaction. */
    public function clearCache(): void
    {
        $this->cache = [];
    }

    public function replace(string $classId, array $rules): void
    {
        $this->db->transactional(function () use ($classId, $rules) {
            $this->db->delete(self::TABLE, ['class_id' => $classId]);
            foreach ($rules as $rule) {
                $this->db->insert(self::TABLE, [
                    'class_id' => $classId,
                    'channel' => $rule['channel'],
                    'locale' => $rule['locale'],
                    'fields' => json_encode(array_values($rule['fields'])),
                ]);
            }
        });
        unset($this->cache[$classId]);
    }
}
