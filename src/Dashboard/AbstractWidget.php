<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Contracts\Service\Attribute\Required;

abstract class AbstractWidget implements WidgetInterface
{
    protected Connection $db;

    #[Required]
    public function setConnection(Connection $db): void
    {
        $this->db = $db;
    }

    /** Objects of the widget's class; by default only those created in the range. */
    protected function objects(WidgetContext $context, bool $inRange = true): QueryBuilder
    {
        $qb = $this->db->createQueryBuilder()
            ->from('objects', 'o')
            ->where('o.classId = :cid')
            ->andWhere("o.type IN ('object', 'variant')")
            ->setParameter('cid', $context->classId());
        if ($inRange) {
            $qb->andWhere($context->rangeSql('o.creationDate'));
        }

        return $qb;
    }

    protected function requireClass(WidgetContext $context): void
    {
        if (!$context->classId()) {
            throw new \InvalidArgumentException('This widget needs a class.');
        }
    }
}
