<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Menu\MenuBuilder;

class MenuController extends AbstractApiController
{
    #[Route('/menu', name: 'catlyn_workspace_api_menu', methods: ['GET'])]
    public function menu(Request $request, MenuBuilder $menu): JsonResponse
    {
        return $this->ok(['sections' => $menu->build($this->account($request))]);
    }
}
