<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

class ConfigController extends AbstractApiController
{
    #[Route('/classes/{class}/config', name: 'catlyn_workspace_api_config_save', methods: ['PUT'])]
    public function save(string $class, Request $request, ClassConfigProvider $configs): JsonResponse
    {
        $user = $this->guard($request, Permissions::CONFIGURE);
        $schema = $this->schemaFor($class);

        return $this->ok(['config' => $configs->save($schema, $this->body($request), $user->getId())]);
    }

    #[Route('/classes/{class}/config', name: 'catlyn_workspace_api_config_reset', methods: ['DELETE'])]
    public function reset(string $class, Request $request, ClassConfigProvider $configs): JsonResponse
    {
        $this->guard($request, Permissions::CONFIGURE);

        return $this->ok(['config' => $configs->reset($this->schemaFor($class))]);
    }
}
