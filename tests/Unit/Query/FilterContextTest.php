<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Query;

use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\Filters;

final class FilterContextTest extends SqliteTestCase
{
    public function testColumnsAreQuotedAndAliased(): void
    {
        $ctx = new FilterContext($this->db->createQueryBuilder(), $this->db, 'x');

        self::assertSame('x."name"', $ctx->column('name'));
        self::assertSame('y."name"', $ctx->withAlias('y')->column('name'));
    }

    public function testColumnMapperRewritesColumns(): void
    {
        // what the classification store does: every key reads one value column, cast for numbers
        $ids = $this->matching(fn (FilterContext $c) => Filters::range(
            $c->withColumns(static fn (string $name, string $default) => 'o.price'),
            'anything',
            ['min' => 30]
        ));

        self::assertSame([2], $ids);
    }

    public function testMapperSurvivesAliasChange(): void
    {
        $ctx = (new FilterContext($this->db->createQueryBuilder(), $this->db))
            ->withColumns(static fn (string $name, string $default) => "mapped($default)")
            ->withAlias('z');

        self::assertSame('mapped(z."name")', $ctx->column('name'));
    }

    public function testAliasesAndParamsAreUnique(): void
    {
        self::assertNotSame(FilterContext::alias(), FilterContext::alias());

        $qb = $this->db->createQueryBuilder();
        $ctx = new FilterContext($qb, $this->db);
        self::assertNotSame($ctx->param('a'), $ctx->param('a'));
        self::assertCount(2, $qb->getParameters());
    }
}
