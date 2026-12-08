<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;
use Vezo\CatlynWorkspaceBundle\Query\ObjectLabelResolver;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectPresenter;
use Vezo\CatlynWorkspaceBundle\FieldType\Container\ClassificationstoreType;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaPath;
use Catlyn\Model\DataObject\ClassDefinition;

/**
 * Small lists the filter widgets and dialogs need: roles, users, relation targets and
 * the keys of a classification store group added in the editor.
 */
class LookupController extends AbstractApiController
{
    private const RELATION_LIMIT = 50;

    #[Route('/roles', name: 'catlyn_workspace_api_roles', methods: ['GET'])]
    public function roles(Request $request): JsonResponse
    {
        $this->guard($request);
        $roles = [];
        foreach ((new User\Role\Listing())->load() as $role) {
            if ($role instanceof User\Role) {
                $roles[] = ['id' => $role->getId(), 'name' => $role->getName()];
            }
        }

        return $this->ok(['roles' => $roles]);
    }

    #[Route('/users', name: 'catlyn_workspace_api_users', methods: ['GET'])]
    public function users(Request $request): JsonResponse
    {
        $this->guard($request);
        $users = [];
        $listing = new User\Listing();
        $listing->setCondition('`type` = ? AND active = 1', ['user']);
        foreach ($listing->getUsers() as $user) {
            $users[] = [
                'id' => $user->getId(),
                'name' => trim($user->getFirstname() . ' ' . $user->getLastname()) ?: $user->getName(),
            ];
        }

        return $this->ok(['users' => $users]);
    }

    /**
     * Candidates for a relation filter: search by key/path, or resolve given ids.
     * Sorted by path so a category tree reads naturally.
     */
    #[Route('/classes/{class}/relation-options', name: 'catlyn_workspace_api_relation_options', methods: ['GET'])]
    public function relationOptions(string $class, Request $request, Connection $db, ObjectLabelResolver $labels): JsonResponse
    {
        $this->guard($request);
        $schema = $this->schemaFor($class);
        $field = SchemaPath::find($schema, (string) $request->query->get('field'));
        if (!$field || !isset($field['relation'])) {
            throw new NotFoundHttpException('Not a relation field.');
        }
        $locale = $request->query->get('locale');

        $ids = array_filter(array_map('intval', explode(',', (string) $request->query->get('ids', ''))));
        if ($ids) {
            return $this->ok(['options' => array_values($this->present($labels->resolve($ids, $locale)))]);
        }

        $qb = $db->createQueryBuilder()
            ->select('id')
            ->from('objects')
            ->where("type IN ('object', 'variant')")
            ->orderBy('path')->addOrderBy('`key`')
            ->setMaxResults(self::RELATION_LIMIT);
        if ($field['relation']['classes']) {
            $qb->andWhere('className IN (' . $qb->createNamedParameter($field['relation']['classes'], ArrayParameterType::STRING) . ')');
        }
        $q = trim((string) $request->query->get('q', ''));
        if ($q !== '') {
            $like = $qb->createNamedParameter('%' . FilterContext::like(mb_strtolower($q)) . '%');
            $qb->andWhere("LOWER(CONCAT(path, `key`)) LIKE $like");
        }

        $found = $qb->executeQuery()->fetchFirstColumn();
        $resolved = $labels->resolve($found, $locale);
        if ($q !== '') {
            $matching = $this->labelMatches($resolved, $q);
            $resolved = array_intersect_key($resolved, array_flip($matching)) ?: $resolved;
        }

        return $this->ok(['options' => array_values($this->present($resolved))]);
    }

    private function labelMatches(array $resolved, string $q): array
    {
        return array_keys(array_filter(
            $resolved,
            static fn ($o) => mb_stripos($o['label'], $q) !== false || mb_stripos($o['path'], $q) !== false
        ));
    }

    private function present(array $resolved): array
    {
        uasort($resolved, static fn ($a, $b) => strcmp($a['path'], $b['path']));

        return array_map(static fn ($o) => [
            'id' => $o['id'],
            'label' => $o['label'],
            'path' => $o['path'],
            'depth' => max(0, substr_count(rtrim($o['path'], '/'), '/') - 1),
        ], $resolved);
    }

    #[Route('/classes/{class}/classificationstore/{field}/groups/{group}', name: 'catlyn_workspace_api_cs_group', requirements: ['group' => '\d+'], methods: ['GET'])]
    public function classificationGroup(string $class, string $field, int $group, Request $request, ObjectPresenter $presenter, ClassificationstoreType $type): JsonResponse
    {
        $this->guard($request);
        $schema = $this->schemaFor($class);
        $definition = $presenter->definition(ClassDefinition::getById($schema['class']['id']), $field);
        if (($schema['fields'][$field]['type'] ?? null) !== 'classificationstore' || !$definition) {
            throw new NotFoundHttpException('Not a classification store field.');
        }

        return $this->ok(['group' => $type->describeGroup($definition, $group, $request->query->get('locale'))
            ?? throw new NotFoundHttpException('Unknown group.')]);
    }
}
