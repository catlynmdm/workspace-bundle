<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lets the classic admin open the workspace without knowing the configured prefix.
 */
class OpenWorkspaceController extends AbstractController
{
    #[Route('/admin/catlyn-workspace', name: 'catlyn_workspace_open', methods: ['GET'])]
    public function open(string $routePrefix): RedirectResponse
    {
        return $this->redirect($routePrefix ?: '/');
    }
}
