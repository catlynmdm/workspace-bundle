<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * What a field type gets to build its WHERE part: quoted columns and bound
 * parameters only, so no value ever ends up in the SQL string.
 */
final class FilterContext
{
    private static int $counter = 0;

    /**
     * @param ?\Closure(string $name, string $default): string $columns maps column names, for
     *        storage where a field's value is not in a column of its own name
     */
    public function __construct(
        private QueryBuilder $qb,
        private Connection $db,
        private string $alias = 'o',
        private ?\Closure $columns = null,
    ) {
    }

    public function withAlias(string $alias): self
    {
        return $alias === $this->alias ? $this : new self($this->qb, $this->db, $alias, $this->columns);
    }

    public function withColumns(?\Closure $columns): self
    {
        return new self($this->qb, $this->db, $this->alias, $columns);
    }

    public function column(string $name): string
    {
        $default = $this->alias . '.' . \Catlyn\Db\Helper::quoteIdentifier($this->db, $name);

        return $this->columns ? ($this->columns)($name, $default) : $default;
    }

    public function quote(string $identifier): string
    {
        return \Catlyn\Db\Helper::quoteIdentifier($this->db, $identifier);
    }

    /** A fresh alias for a subquery, so several nested filters can sit side by side. */
    public static function alias(string $prefix = 'n'): string
    {
        return $prefix . (++self::$counter);
    }

    public function param(mixed $value, ParameterType|int $type = ParameterType::STRING): string
    {
        return $this->qb->createNamedParameter($value, $type, ':f' . (++self::$counter));
    }

    public function listParam(array $values, bool $numeric = false): string
    {
        return $this->qb->createNamedParameter(
            array_values($values),
            $numeric ? ArrayParameterType::INTEGER : ArrayParameterType::STRING,
            ':f' . (++self::$counter)
        );
    }

    public function builder(): QueryBuilder
    {
        return $this->qb;
    }

    public function where(string $expression): void
    {
        $this->qb->andWhere($expression);
    }

    public static function like(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
