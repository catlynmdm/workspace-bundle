<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject\ClassDefinition;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\I18n\DataModelLabels;

class ClassController extends AbstractApiController
{
    #[Route('/classes', name: 'catlyn_workspace_api_classes', methods: ['GET'])]
    public function list(Request $request, Connection $db, DataModelLabels $labels): JsonResponse
    {
        $this->guard($request);

        $counts = $db->fetchAllKeyValue(
            "SELECT classId, COUNT(*) FROM objects WHERE type IN ('object', 'variant') GROUP BY classId"
        );

        $classes = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $classes[] = [
                'id' => $class->getId(),
                'name' => $class->getName(),
                'title' => $labels->label($class->getTitle() ?: $class->getName()),
                'icon' => $class->getIcon() ?: null,
                'count' => (int) ($counts[$class->getId()] ?? 0),
            ];
        }
        usort($classes, static fn ($a, $b) => strcasecmp($a['title'], $b['title']));

        return $this->ok(['classes' => $classes]);
    }

    #[Route('/classes/{class}/schema', name: 'catlyn_workspace_api_schema', methods: ['GET'])]
    public function schema(string $class, Request $request, ClassConfigProvider $configs, DataModelLabels $labels): JsonResponse
    {
        $this->guard($request);
        $schema = $this->schemaFor($class);

        return $this->ok(['schema' => $labels->tree($schema), 'config' => $labels->config($configs->get($schema))]);
    }
}
