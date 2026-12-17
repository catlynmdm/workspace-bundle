<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Config\ConfigTransfer;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * The workspace configuration as a YAML file. Settings managers move the runtime settings;
 * channels, class configuration and completeness rules also need the class configure permission.
 */
class ConfigTransferController extends AbstractApiController
{
    public function __construct(private ConfigTransfer $transfer)
    {
    }

    #[Route('/settings/transfer', name: 'catlyn_workspace_api_transfer_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $parts = $this->parts($this->manager($request));

        return new Response($this->transfer->exportYaml($parts), Response::HTTP_OK, [
            'Content-Type' => 'application/yaml; charset=utf-8',
            'Content-Disposition' => sprintf('attachment; filename="catlyn-workspace-%s.yaml"', date('Y-m-d')),
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Body: {yaml}. Shows what an import would change; saves nothing. */
    #[Route('/settings/transfer/preview', name: 'catlyn_workspace_api_transfer_preview', methods: ['POST'])]
    public function preview(Request $request): JsonResponse
    {
        return $this->run($request, true);
    }

    /** Body: {yaml}. Saves the whole file or, when any part is invalid, nothing. */
    #[Route('/settings/transfer', name: 'catlyn_workspace_api_transfer_import', methods: ['POST'])]
    public function import(Request $request): JsonResponse
    {
        return $this->run($request, false);
    }

    private function run(Request $request, bool $dryRun): JsonResponse
    {
        $user = $this->manager($request);
        $yaml = $this->body($request)['yaml'] ?? null;
        try {
            if (!is_string($yaml) || trim($yaml) === '') {
                throw new ValidationFailed(['file' => 'Choose a YAML file exported from Catlyn.']);
            }
            $result = $this->transfer->apply($this->transfer->parse($yaml), $user->getId(), $dryRun, $this->parts($user));
        } catch (ValidationFailed $e) {
            return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->ok($result + ['applied' => !$dryRun]);
    }

    /** @return list<string> */
    private function parts(User $user): array
    {
        return $user->isAllowed(Permissions::CONFIGURE) ? [ConfigTransfer::SETTINGS, ConfigTransfer::CLASSES] : [ConfigTransfer::SETTINGS];
    }

    private function manager(Request $request): User
    {
        $user = $this->account($request);
        if (!$user->isAllowed(Permissions::MANAGE_SETTINGS)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => Permissions::MANAGE_SETTINGS]));
        }

        return $user;
    }
}
