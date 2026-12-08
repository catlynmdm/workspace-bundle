<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard\Widget;

use Catlyn\Model\DataObject\Concrete;
use Doctrine\DBAL\ArrayParameterType;
use Vezo\CatlynWorkspaceBundle\Dashboard\AbstractWidget;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;
use Vezo\CatlynWorkspaceBundle\Query\ObjectLabelResolver;

/** Latest edits in the range, limited to objects the user may view. */
class RecentChangesWidget extends AbstractWidget
{
    public function __construct(private ObjectLabelResolver $labels)
    {
    }

    public function name(): string
    {
        return 'recent';
    }

    public function describe(): array
    {
        return ['size' => 2, 'class' => true, 'options' => ['limit' => 8]];
    }

    public function data(WidgetContext $context): array
    {
        $this->requireClass($context);
        $limit = max(1, min(50, (int) $context->option('limit', 8)));
        $rows = $this->objects($context, false)
            ->select('o.id', 'o.creationDate', 'o.modificationDate', 'o.userModification', 'o.published', 'o.versionCount')
            ->andWhere($context->rangeSql('o.modificationDate'))
            ->orderBy('o.modificationDate', 'DESC')
            ->setMaxResults($limit * 3)
            ->fetchAllAssociative();

        $visible = [];
        foreach ($rows as $row) {
            $object = Concrete::getById((int) $row['id']);
            if ($object && $object->isAllowed('view', $context->user)) {
                $visible[] = $row;
            }
            if (count($visible) >= $limit) {
                break;
            }
        }

        $labels = $this->labels->resolve(array_column($visible, 'id'), $context->locale);
        $userIds = array_values(array_filter(array_map('intval', array_column($visible, 'userModification'))));
        $users = $userIds ? $this->db->fetchAllAssociativeIndexed(
            'SELECT id, name, firstname, lastname FROM users WHERE id IN (?)',
            [$userIds],
            [ArrayParameterType::INTEGER]
        ) : [];

        return ['items' => array_map(static function (array $row) use ($labels, $users) {
            $user = $users[(int) $row['userModification']] ?? null;

            return [
                'id' => (int) $row['id'],
                'label' => $labels[(int) $row['id']]['label'] ?? (string) $row['id'],
                'modified' => (int) $row['modificationDate'],
                'created' => (int) $row['versionCount'] <= 1,
                'published' => (bool) $row['published'],
                'user' => $user ? (trim($user['firstname'] . ' ' . $user['lastname']) ?: $user['name']) : null,
            ];
        }, $visible)];
    }
}
