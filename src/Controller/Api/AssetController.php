<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\Asset;
use Catlyn\Model\Element\Service as ElementService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\FieldType\AssetPresenter;

/**
 * Asset search and upload for the image and relation pickers.
 */
class AssetController extends AbstractApiController
{
    private const LIMIT = 40;

    #[Route('/assets', name: 'catlyn_workspace_api_assets', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $this->requireAssets($user);

        $listing = new Asset\Listing();
        $conditions = ["type <> 'folder'"];
        $params = [];
        if ($type = $request->query->get('type')) {
            $conditions[] = 'type = ?';
            $params[] = (string) $type;
        }
        if ($q = mb_strtolower(trim((string) $request->query->get('q', '')))) {
            $conditions[] = 'LOWER(CONCAT(path, filename)) LIKE ?';
            $params[] = '%' . addcslashes($q, '\\%_') . '%';
        }
        $listing->setCondition(implode(' AND ', $conditions), $params);
        $listing->setOrderKey('modificationDate')->setOrder('DESC')->setLimit(self::LIMIT);

        $assets = [];
        foreach ($listing->getAssets() as $asset) {
            if ($asset->isAllowed('view', $user)) {
                $assets[] = AssetPresenter::present($asset, AssetPresenter::GRID_THUMBNAIL);
            }
        }

        return $this->ok(['assets' => $assets]);
    }

    #[Route('/assets', name: 'catlyn_workspace_api_assets_upload', methods: ['POST'])]
    public function upload(Request $request, string $uploadFolder, int $maxUploadMb): JsonResponse
    {
        $user = $this->guard($request);
        $this->requireAssets($user);

        $file = $request->files->get('file');
        if (!$file || !$file->isValid()) {
            throw new BadRequestHttpException('No file uploaded.');
        }
        if ($file->getSize() > $maxUploadMb * 1024 * 1024) {
            throw new BadRequestHttpException($this->i18n->trans('Files can be at most %size% MB.', ['%size%' => $maxUploadMb]));
        }

        $folder = Asset\Service::createFolderByPath($uploadFolder);
        if (!$folder->isAllowed('create', $user)) {
            throw new AccessDeniedHttpException($this->i18n->trans('You cannot upload into %folder%.', ['%folder%' => $uploadFolder]));
        }

        $filename = ElementService::getValidKey($file->getClientOriginalName(), 'asset') ?: 'upload';
        $probe = new Asset();
        $probe->setParent($folder);
        $probe->setFilename($filename);
        $filename = Asset\Service::getUniqueKey($probe);

        $asset = Asset::create($folder->getId(), [
            'filename' => $filename,
            'sourcePath' => $file->getPathname(),
            'userOwner' => $user->getId(),
            'userModification' => $user->getId(),
        ]);

        return $this->ok(['asset' => AssetPresenter::present($asset, AssetPresenter::GRID_THUMBNAIL)], 201);
    }

    private function requireAssets(\Catlyn\Model\User $user): void
    {
        if (!$user->isAllowed('assets')) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => 'assets']));
        }
    }
}
