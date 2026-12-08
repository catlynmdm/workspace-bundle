<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Query;

use PHPUnit\Framework\Attributes\DataProvider;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\Filters;

final class FiltersTest extends SqliteTestCase
{
    public static function textCases(): iterable
    {
        yield 'contains, case-insensitive' => [['value' => 'SHOE'], [1, 2]];
        yield 'starts' => [['op' => 'starts', 'value' => 'blue'], [2]];
        yield 'equals is exact' => [['op' => 'eq', 'value' => 'Green Hat'], [3]];
        yield 'empty' => [['op' => 'empty'], [4]];
        yield 'not empty' => [['op' => 'notEmpty'], [1, 2, 3, 5]];
        yield 'blank value is no filter' => [['value' => '   '], null];
    }

    #[DataProvider('textCases')]
    public function testText(array $filter, ?array $expected): void
    {
        self::assertSame($expected, $this->matching(fn (FilterContext $c) => Filters::text($c, 'name', $filter)));
    }

    public static function rangeCases(): iterable
    {
        yield 'min' => [['min' => 25], [2, 3]];
        yield 'max' => [['max' => '10.5'], [1, 5]];
        yield 'both' => [['min' => 6, 'max' => 30], [1, 3]];
        yield 'non-numeric is ignored' => [['min' => 'abc'], null];
        yield 'empty' => [[], null];
    }

    #[DataProvider('rangeCases')]
    public function testRange(array $filter, ?array $expected): void
    {
        self::assertSame($expected, $this->matching(fn (FilterContext $c) => Filters::range($c, 'price', $filter)));
    }

    public function testIn(): void
    {
        self::assertSame([1, 2, 5], $this->matching(fn (FilterContext $c) => Filters::in($c, 'color', ['values' => ['red', 'blue']])));
        self::assertSame([3], $this->matching(fn (FilterContext $c) => Filters::in($c, 'color', ['value' => 'green'])));
        self::assertSame([3], $this->matching(fn (FilterContext $c) => Filters::in($c, 'id', ['values' => ['3']], true)));
        self::assertNull($this->matching(fn (FilterContext $c) => Filters::in($c, 'color', ['values' => ['', null]])));
    }

    public function testAnyInList(): void
    {
        self::assertSame([1, 4], $this->matching(fn (FilterContext $c) => Filters::anyInList($c, 'tags', ['kids'])));
        self::assertSame([1, 2, 5], $this->matching(fn (FilterContext $c) => Filters::anyInList($c, 'tags', ['sport', 'sale'])));
        // "port" must not match inside "sport"
        self::assertSame([], $this->matching(fn (FilterContext $c) => Filters::anyInList($c, 'tags', ['port'])));
        self::assertNull($this->matching(fn (FilterContext $c) => Filters::anyInList($c, 'tags', [])));
    }

    public function testBoolean(): void
    {
        self::assertSame([1, 4], $this->matching(fn (FilterContext $c) => Filters::boolean($c, 'flag', ['is' => 'yes'])));
        self::assertSame([2, 5], $this->matching(fn (FilterContext $c) => Filters::boolean($c, 'flag', ['is' => 'no'])));
        self::assertSame([3], $this->matching(fn (FilterContext $c) => Filters::boolean($c, 'flag', ['is' => 'empty'])));
        self::assertNull($this->matching(fn (FilterContext $c) => Filters::boolean($c, 'flag', [])));
    }

    public function testPresence(): void
    {
        self::assertSame([1, 2, 4, 5], $this->matching(fn (FilterContext $c) => Filters::presence($c, 'tags', ['is' => 'yes'])));
        self::assertSame([3], $this->matching(fn (FilterContext $c) => Filters::presence($c, 'tags', ['is' => 'no'])));
    }

    public function testDateRangePresets(): void
    {
        self::assertSame([5], $this->matching(fn (FilterContext $c) => Filters::dateRange($c, 'created', ['preset' => 'today'])));
        self::assertSame([1, 5], $this->matching(fn (FilterContext $c) => Filters::dateRange($c, 'created', ['preset' => 'last7'])));
        self::assertSame([3], $this->matching(fn (FilterContext $c) => Filters::dateRange($c, 'created', ['preset' => 'future'])));
        self::assertNull($this->matching(fn (FilterContext $c) => Filters::dateRange($c, 'created', ['preset' => 'nonsense'])));
    }

    public function testDateRangeIsInclusiveOfTheLastDay(): void
    {
        $today = date('Y-m-d');
        self::assertSame([1, 5], $this->matching(fn (FilterContext $c) => Filters::dateRange($c, 'created', ['from' => date('Y-m-d', strtotime('-3 days')), 'to' => $today])));
        // impossible dates are dropped, not rolled over into the next year
        self::assertNull($this->matching(fn (FilterContext $c) => Filters::dateRange($c, 'created', ['from' => '2024-13-45'])));
    }

    // SQLite has no default LIKE escape, so check the bound value MySQL gets
    public function testLikeWildcardsAreEscaped(): void
    {
        $qb = $this->db->createQueryBuilder();
        Filters::text(new FilterContext($qb, $this->db), 'name', ['op' => 'starts', 'value' => '50%_Off']);

        self::assertContains('50\\%\\_off%', $qb->getParameters());
    }

    public function testValuesAreBoundNotInlined(): void
    {
        $qb = $this->db->createQueryBuilder();
        $sql = Filters::text(new FilterContext($qb, $this->db), 'name', ['value' => "x' OR 1=1 --"]);

        self::assertStringNotContainsString('OR 1=1', (string) $sql);
        self::assertContains("%x' or 1=1 --%", $qb->getParameters());
    }
}
