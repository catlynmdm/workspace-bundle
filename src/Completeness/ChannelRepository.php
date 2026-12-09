<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Completeness;

use Catlyn\Tool;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Output channels (web shop, print, marketplace...). A channel without locales
 * covers every language of the system.
 */
class ChannelRepository
{
    private const TABLE = 'catlyn_workspace_channel';

    private ?array $cache = null;

    public function __construct(private Connection $db)
    {
    }

    /** @return list<array{code: string, name: string, icon: ?string, locales: list<string>, activeLocales: list<string>}> */
    public function all(): array
    {
        if ($this->cache === null) {
            $valid = Tool::getValidLanguages();
            $rows = $this->db->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' ORDER BY sort, name');
            $this->cache = array_map(static function (array $row) use ($valid) {
                $locales = array_values(array_intersect(json_decode($row['locales'], true) ?: [], $valid));

                return [
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'icon' => $row['icon'],
                    'locales' => $locales,
                    'activeLocales' => $locales ?: $valid,
                ];
            }, $rows);
        }

        return $this->cache;
    }

    public function get(?string $code): ?array
    {
        foreach ($this->all() as $channel) {
            if ($channel['code'] === $code) {
                return $channel;
            }
        }

        return null;
    }

    /** The requested channel, else the first one. */
    public function resolve(?string $code): ?array
    {
        return $this->get($code) ?? ($this->all()[0] ?? null);
    }

    /** Forgets what was read, after a rolled-back transaction. */
    public function clearCache(): void
    {
        $this->cache = null;
    }

    /** Replaces all channels; scores of removed channels go too. */
    public function replace(array $channels): void
    {
        $this->db->transactional(function () use ($channels) {
            $this->db->executeStatement('DELETE FROM ' . self::TABLE);
            foreach (array_values($channels) as $i => $c) {
                $this->db->insert(self::TABLE, [
                    'code' => $c['code'],
                    'name' => $c['name'],
                    'icon' => $c['icon'] ?? null,
                    'locales' => json_encode(array_values($c['locales'] ?? [])),
                    'sort' => $i,
                ]);
            }
            $codes = array_column($channels, 'code');
            $this->db->executeStatement(
                'DELETE FROM catlyn_workspace_completeness WHERE channel NOT IN (?)',
                [$codes ?: ['']],
                [ArrayParameterType::STRING]
            );
            $this->db->executeStatement(
                'DELETE FROM catlyn_workspace_completeness_rule WHERE channel NOT IN (?)',
                [$codes ?: ['']],
                [ArrayParameterType::STRING]
            );
        });
        $this->cache = null;
    }
}
