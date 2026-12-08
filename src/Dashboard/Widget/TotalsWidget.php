<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Doctrine\DBAL\ArrayParameterType;
use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\CategoryTree;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;

/** Object, published, category and user counts. The range only drives the "new" figure. */
class TotalsWidget extends AbstractWidget
{
    public function __construct(private CategoryTree $categories)
    {
    }

    public function name(): string
    {
        return 'totals';
    }

    public function describe(): array
    {
        return ['size' => 3, 'class' => true, 'options' => ['categoryField' => null]];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $row = $this->objects($context, false)
            ->select('COUNT(*) AS total', 'COALESCE(SUM(o.published), 0) AS published', 'COALESCE(SUM(' . $context->rangeSql('o.creationDate') . '), 0) AS new')
            ->fetchAssociative();

        $tiles = [
            ['key' => 'objects', 'value' => (int) $row['total'], 'new' => (int) $row['new']],
            ['key' => 'published', 'value' => (int) $row['published'], 'of' => (int) $row['total']],
        ];

        $field = $this->categories->field($context->schema, $context->option('categoryField'));
        $classIds = $field ? $this->categories->targetClassIds($field) : [];
        if ($classIds) {
            $tiles[] = [
                'key' => 'categories',
                'value' => (int) $this->db->fetchOne(
                    "SELECT COUNT(*) FROM objects WHERE classId IN (?) AND type = 'object'",
                    [$classIds],
                    [ArrayParameterType::STRING]
                ),
                'field' => $field['title'],
            ];
        }
        $tiles[] = ['key' => 'users', 'value' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM users WHERE type = 'user' AND active = 1")];

        return ['tiles' => $tiles];
    }
}
