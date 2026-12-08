<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

/**
 * Runs filter SQL against a small in-memory table, so tests check which rows match
 * rather than what the SQL string looks like.
 */
abstract class SqliteTestCase extends TestCase
{
    protected Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT, price REAL, flag INTEGER, tags TEXT, created INTEGER, color TEXT)');
        $day = 86400;
        $now = time();
        $rows = [
            [1, 'Red Shoe', 10.5, 1, ',sport,kids,', $now - 2 * $day, 'red'],
            [2, 'Blue shoe', 99, 0, ',sport,', $now - 40 * $day, 'blue'],
            [3, 'Green Hat', 25, null, null, $now + 3 * $day, 'green'],
            [4, '', null, 1, ',kids,', null, null],
            [5, '50% Off_Tag', 5, 0, ',sale,', $now - 60, 'red'],
        ];
        foreach ($rows as $r) {
            $this->db->insert('items', array_combine(['id', 'name', 'price', 'flag', 'tags', 'created', 'color'], $r));
        }
    }

    /**
     * Ids matched by the condition $build returns, in id order.
     *
     * @param callable(FilterContext): ?string $build
     * @return int[]|null null when the filter produced no condition
     */
    protected function matching(callable $build): ?array
    {
        $qb = $this->db->createQueryBuilder()->select('o.id')->from('items', 'o')->orderBy('o.id');
        $sql = $build(new FilterContext($qb, $this->db));
        if ($sql === null) {
            return null;
        }
        $qb->where($sql);

        return array_map('intval', $qb->executeQuery()->fetchFirstColumn());
    }
}
