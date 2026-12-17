<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\Asset;
use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\Element\Tag;
use Catlyn\Model\User;
use Catlyn\Model\Version;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vezo\CatlynWorkspaceBundle\Asset\AssetLibrary;
use Vezo\CatlynWorkspaceBundle\Asset\ChunkedUploads;
use Vezo\CatlynWorkspaceBundle\Asset\MetadataFields;
use Vezo\CatlynWorkspaceBundle\Asset\ShareLinks;
use Vezo\CatlynWorkspaceBundle\Asset\NewAsset;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Job\JobService;

/**
 * The asset library (DAM): folders, browsing with search and type filter, upload,
 * metadata, rename, move, replace, delete and bulk actions, with asset workspace rights.
 */
class AssetLibraryController extends AbstractApiController
{
    public const PERMISSION = 'assets';


    public function __construct(
        private AssetLibrary $library,
        private int $maxUploadMb,
        private ChunkedUploads $uploads,
        private JobService $jobs,
        #[Autowire('%catlyn_workspace.upload_job_mb%')]
        private int $uploadJobMb,
        private ShareLinks $shares,
        private MetadataFields $fields,
    )
    {
    }

    #[Route('/asset-library/folders', name: 'catlyn_workspace_api_dam_folders', methods: ['GET'])]
    public function folders(Request $request): JsonResponse
    {
        $user = $this->damUser($request);

        return $this->ok(['folders' => $this->library->folders($user, $this->folder($request->query->getInt('parent', 1), $user, 'list'))]);
    }

    #[Route('/asset-library/folders', name: 'catlyn_workspace_api_dam_folder_create', methods: ['POST'])]
    public function createFolder(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $data = $this->body($request);
        $parent = $this->folder((int) ($data['parentId'] ?? 1), $user, 'create');
        try {
            $name = $this->validName((string) ($data['name'] ?? ''), $parent, null);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
        $folder = Asset\Service::createFolderByPath(rtrim($parent->getRealFullPath(), '/') . '/' . $name);

        return $this->ok(['folder' => ['id' => $folder->getId(), 'name' => $folder->getFilename(), 'path' => $folder->getRealFullPath(), 'hasChildren' => false]], Response::HTTP_CREATED);
    }

    /** Body: {name?, parentId?}. */
    #[Route('/asset-library/folders/{id}', name: 'catlyn_workspace_api_dam_folder_update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function updateFolder(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $folder = $this->folder($id, $user, 'view');
        if ($folder->getId() === 1) {
            throw new AccessDeniedHttpException('The root folder cannot be changed.');
        }
        try {
            $this->relocate($folder, $this->body($request), $user);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['folder' => ['id' => $folder->getId(), 'name' => $folder->getFilename(), 'path' => $folder->getRealFullPath()]]);
    }

    /** Deletes a folder with everything in it; the client repeats the folder name. */
    #[Route('/asset-library/folders/{id}', name: 'catlyn_workspace_api_dam_folder_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteFolder(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $folder = $this->folder($id, $user, 'delete');
        if ($folder->getId() === 1) {
            throw new AccessDeniedHttpException('The root folder cannot be deleted.');
        }
        if (($this->body($request)['confirm'] ?? null) !== $folder->getFilename()) {
            return $this->invalid(new ValidationFailed(['confirm' => 'Type the folder name to confirm.']));
        }
        $folder->delete();

        return $this->ok(['deleted' => true]);
    }

    /** Query: folder (id, default the root), deep (0/1), q, type, ext, tag, usage (used, unused), missing (metadata name), status (active, expired), offset, limit, sort (name, date, type), desc. */
    #[Route('/asset-library', name: 'catlyn_workspace_api_dam_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $folder = $this->folder($request->query->getInt('folder', 1), $user, 'list');
        $page = $this->library->page(
            $user,
            $folder,
            $request->query->getBoolean('deep', $folder->getId() === 1),
            trim((string) $request->query->get('q', '')),
            $request->query->get('type') ?: null,
            $request->query->getInt('offset'),
            $request->query->getInt('limit', 60),
            (string) $request->query->get('sort', 'name'),
            $request->query->getBoolean('desc'),
            array_map('strval', array_intersect_key($request->query->all(), array_flip(AssetLibrary::FILTERS))),
        );

        return $this->ok($page + [
            'folder' => ['id' => $folder->getId(), 'path' => $folder->getRealFullPath(), 'crumbs' => $this->crumbs($folder)],
            'canUpload' => $folder->isAllowed('create', $user),
            'types' => AssetLibrary::TYPES,
            'storage' => $this->library->storage(),
            'chunkSize' => ChunkedUploads::CHUNK_SIZE,
            'maxUploadMb' => $this->maxUploadMb,
        ]);
    }

    #[Route('/asset-library/{id}', name: 'catlyn_workspace_api_dam_get', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function get(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);

        return $this->ok(['asset' => $this->library->detail($user, $this->asset($id, $user, 'view'))]);
    }

    /** Body: {filename?, parentId?, tags?: [ids], metadata?: {name: {language: value}}}; '' is all languages. */
    #[Route('/asset-library/{id}', name: 'catlyn_workspace_api_dam_update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $asset = $this->asset($id, $user, 'view');
        $data = $this->body($request);
        try {
            if (is_array($data['metadata'] ?? null)) {
                $this->may($asset, 'publish', $user);
                $this->library->setMetadata($asset, $data['metadata']);
            }
            if (is_array($data['tags'] ?? null)) {
                $this->mayTag($user);
                Tag::setTagsForElement('asset', $id, $this->tagList($data['tags']));
            }
            $this->relocate($asset, $data, $user);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
        $asset->setUserModification($user->getId());
        $asset->save();

        return $this->ok(['asset' => $this->library->detail($user, Asset::getById($id, ['force' => true]) ?? $asset)]);
    }

    /** Multipart: file, folderId (default the root). */
    #[Route('/asset-library/upload', name: 'catlyn_workspace_api_dam_upload', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $folder = $this->folder((int) $request->request->get('folderId', 1), $user, 'create');
        try {
            $file = $this->uploaded($request);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
        $asset = NewAsset::create($folder, $file->getClientOriginalName(), $file->getPathname(), $user);

        return $this->ok(['asset' => AssetLibrary::tile($asset)], Response::HTTP_CREATED);
    }

    /** Replaces the file, keeping the asset, its links and metadata; the old file stays in the versions. */
    #[Route('/asset-library/{id}/file', name: 'catlyn_workspace_api_dam_replace', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function replace(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $asset = $this->asset($id, $user, 'publish');
        try {
            $file = $this->uploaded($request);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
        $stream = fopen($file->getPathname(), 'r');
        $asset->setStream($stream);
        $asset->setCustomSetting('thumbnails', null);
        $asset->setUserModification($user->getId());
        $asset->save();

        return $this->ok(['asset' => $this->library->detail($user, Asset::getById($id, ['force' => true]) ?? $asset)]);
    }

    #[Route('/asset-library/{id}/download', name: 'catlyn_workspace_api_dam_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(int $id, Request $request): Response
    {
        $user = $this->damUser($request);
        $asset = $this->asset($id, $user, 'view');
        $response = new StreamedResponse(static function () use ($asset): void {
            $stream = $asset->getStream();
            if (is_resource($stream)) {
                fpassthru($stream);
            }
        });
        $response->headers->set('Content-Type', (string) $asset->getMimeType());
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $request->query->getBoolean('inline') ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            (string) $asset->getFilename(),
            ElementService::getValidKey((string) $asset->getFilename(), 'asset') ?: 'download',
        ));

        return $response;
    }

    /** An asset in use is only deleted with {force: true}, after the client showed where it is used. */
    #[Route('/asset-library/{id}', name: 'catlyn_workspace_api_dam_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $asset = $this->asset($id, $user, 'delete');
        $used = $asset->getDependencies()->getRequiredByTotalCount();
        if ($used > 0 && empty($this->body($request)['force'])) {
            return $this->ok(['error' => 'in_use', 'message' => $this->i18n->trans('%name% is used by %usage% elements.', ['%name%' => (string) $asset->getFilename(), '%usage%' => $used]), 'usage' => $used], Response::HTTP_CONFLICT);
        }
        $asset->delete();

        return $this->ok(['deleted' => true]);
    }

    /** Body: {name, size, folderId, path?}. path ("Shoot/Day 1") puts the file in sub folders, made as needed. Starts an upload that arrives in parts of chunkSize bytes. */
    #[Route('/asset-library/uploads', name: 'catlyn_workspace_api_dam_upload_start', methods: ['POST'])]
    public function startUpload(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $data = $this->body($request);
        $folder = $this->folder((int) ($data['folderId'] ?? 1), $user, 'create');
        try {
            $folder = $this->subfolder($folder, (string) ($data['path'] ?? ''), $user);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
        $name = trim((string) ($data['name'] ?? ''));
        $size = (int) ($data['size'] ?? -1);
        $errors = [];
        if ($name === '' || (ElementService::getValidKey($name, 'asset') ?: '') === '') {
            $errors['name'] = 'The file needs a name.';
        }
        if ($size < 0 || $size > $this->maxUploadMb * 1024 * 1024) {
            $errors['size'] = $this->i18n->trans('Files can be at most %size% MB.', ['%size%' => $this->maxUploadMb]);
        }
        if ($errors) {
            return $this->invalid(new ValidationFailed($errors));
        }

        return $this->ok([
            'id' => $this->uploads->start((int) $user->getId(), (int) $folder->getId(), $name, $size),
            'chunkSize' => ChunkedUploads::CHUNK_SIZE,
        ], Response::HTTP_CREATED);
    }

    /** The raw bytes of part {index}, counting from 0. */
    #[Route('/asset-library/uploads/{upload}/{index}', name: 'catlyn_workspace_api_dam_upload_part', requirements: ['upload' => '[a-f0-9]{32}', 'index' => '\d+'], methods: ['PUT'])]
    public function uploadPart(string $upload, int $index, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        try {
            $meta = $this->uploads->append($upload, (int) $user->getId(), $index, (string) $request->getContent());
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->invalid(new ValidationFailed(['part' => $e->getMessage()]));
        }

        return $this->ok(['received' => $meta['received'], 'size' => $meta['size']]);
    }

    /**
     * Body: {duplicates?: ask|keep}. With "ask" (the default) a file that is already in the
     * library comes back as 409 with the matching assets, and the upload stays open.
     * Files over upload_job_mb become the asset in a job: 202 with the job.
     */
    #[Route('/asset-library/uploads/{upload}/complete', name: 'catlyn_workspace_api_dam_upload_complete', requirements: ['upload' => '[a-f0-9]{32}'], methods: ['POST'])]
    public function completeUpload(string $upload, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        try {
            $meta = $this->uploads->meta($upload, (int) $user->getId());
            $file = $this->uploads->file($upload, (int) $user->getId());
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->invalid(new ValidationFailed(['part' => $e->getMessage()]));
        }
        $folder = $this->folder($meta['folder'], $user, 'create');
        if (($this->body($request)['duplicates'] ?? 'ask') !== 'keep') {
            $same = $this->library->duplicates($user, (string) md5_file($file));
            if ($same) {
                return $this->ok(['error' => 'duplicate', 'message' => $this->i18n->trans('%name% is in the library already.', ['%name%' => $meta['name']]), 'duplicates' => $same], Response::HTTP_CONFLICT);
            }
        }
        if ($meta['size'] > $this->uploadJobMb * 1024 * 1024) {
            $job = $this->jobs->startOnIds('asset_upload', [(int) $folder->getId()], ['upload' => $upload], $user, $meta['name']);

            return $this->ok(['job' => $job], Response::HTTP_ACCEPTED);
        }
        try {
            $asset = NewAsset::create($folder, $meta['name'], $file, $user);
        } finally {
            $this->uploads->remove($upload);
        }

        return $this->ok(['asset' => AssetLibrary::tile($asset)], Response::HTTP_CREATED);
    }

    #[Route('/asset-library/uploads/{upload}', name: 'catlyn_workspace_api_dam_upload_cancel', requirements: ['upload' => '[a-f0-9]{32}'], methods: ['DELETE'])]
    public function cancelUpload(string $upload, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        try {
            $this->uploads->meta($upload, (int) $user->getId());
        } catch (\OutOfBoundsException) {
            return $this->ok(['cancelled' => true]);
        }
        $this->uploads->remove($upload);

        return $this->ok(['cancelled' => true]);
    }

    /** Body: {ids}. Packs the files the user may see into one ZIP as a job; the jobs menu offers it. */
    #[Route('/asset-library/zip', name: 'catlyn_workspace_api_dam_zip', methods: ['POST'])]
    public function zip(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $ids = array_map('intval', (array) ($this->body($request)['ids'] ?? []));
        try {
            $job = $this->jobs->startOnIds('asset_zip', $ids, [], $user, '');
        } catch (\InvalidArgumentException $e) {
            return $this->ok(['error' => 422, 'message' => $e->getMessage()], 422);
        }
        unset($job['payload']['ids']);

        return $this->ok(['job' => $job], 202);
    }

    #[Route('/asset-library/tags', name: 'catlyn_workspace_api_dam_tags', methods: ['GET'])]
    public function tags(Request $request): JsonResponse
    {
        $user = $this->damUser($request);

        return $this->ok([
            'tags' => $this->library->allTags(),
            'canAssign' => $user->isAllowed('tags_assignment'),
            'canCreate' => $user->isAllowed('tags_configuration'),
        ]);
    }

    /** Body: {name}; "a/b" creates b under a, making a when needed. */
    #[Route('/asset-library/tags', name: 'catlyn_workspace_api_dam_tag_create', methods: ['POST'])]
    public function createTag(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        if (!$user->isAllowed('tags_configuration')) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => 'tags_configuration']));
        }
        $parts = array_values(array_filter(array_map('trim', explode('/', (string) ($this->body($request)['name'] ?? ''))), static fn (string $p) => $p !== ''));
        if (!$parts || array_filter($parts, static fn (string $p) => mb_strlen($p) > 255)) {
            return $this->invalid(new ValidationFailed(['name' => 'Give the tag a name.']));
        }
        $parent = 0;
        $tag = null;
        foreach ($parts as $i => $part) {
            $tag = Tag::getByPath(implode('/', array_slice($parts, 0, $i + 1)));
            if (!$tag) {
                $tag = new Tag();
                $tag->setName($part);
                $tag->setParentId($parent);
                $tag->save();
            }
            $parent = (int) $tag->getId();
        }

        return $this->ok(['tag' => AssetLibrary::tag($tag)], Response::HTTP_CREATED);
    }

    /** Puts the asset back to an older version: file and metadata; the current state becomes a version too. */
    #[Route('/asset-library/{id}/versions/{versionId}/restore', name: 'catlyn_workspace_api_dam_version_restore', requirements: ['id' => '\d+', 'versionId' => '\d+'], methods: ['POST'])]
    public function restoreVersion(int $id, int $versionId, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $this->may($this->asset($id, $user, 'publish'), 'versions', $user);
        $version = Version::getById($versionId);
        if (!$version || $version->getCtype() !== 'asset' || $version->getCid() !== $id) {
            throw new NotFoundHttpException('Version not found.');
        }
        $old = $version->loadData();
        if (!$old instanceof Asset) {
            throw new NotFoundHttpException('The version cannot be read.');
        }
        $old->setUserModification($user->getId());
        $old->setCustomSetting('thumbnails', null);
        $old->save(['versionNote' => sprintf('Restored version %d', $versionId)]);

        return $this->ok(['asset' => $this->library->detail($user, Asset::getById($id, ['force' => true]) ?? $old)]);
    }

    /**
     * Body: {action: move|delete|tag|metadata, ids: [...], folderId?, force?, tagIds?, metadata?};
     * reports per asset what was refused.
     */
    #[Route('/asset-library/bulk', name: 'catlyn_workspace_api_dam_bulk', methods: ['POST'])]
    public function bulk(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $data = $this->body($request);
        $action = $data['action'] ?? null;
        $ids = array_slice(array_values(array_unique(array_map('intval', (array) ($data['ids'] ?? [])))), 0, 500);
        if (!in_array($action, ['move', 'delete', 'tag', 'metadata'], true) || !$ids) {
            return $this->invalid(new ValidationFailed(['action' => 'Choose an action and at least one asset.']));
        }
        $target = $action === 'move' ? $this->folder((int) ($data['folderId'] ?? 0), $user, 'create') : null;
        $tags = [];
        if ($action === 'tag') {
            $this->mayTag($user);
            $tags = $this->tagList((array) ($data['tagIds'] ?? []));
            if (!$tags) {
                return $this->invalid(new ValidationFailed(['tagIds' => 'Choose at least one tag.']));
            }
        }
        if ($action === 'metadata' && (!is_array($data['metadata'] ?? null) || !$data['metadata'])) {
            return $this->invalid(new ValidationFailed(['metadata' => 'Fill in at least one value.']));
        }

        $done = 0;
        $failed = [];
        foreach ($ids as $id) {
            $asset = Asset::getById($id);
            if (!$asset || $asset instanceof Asset\Folder) {
                $failed[] = ['id' => $id, 'reason' => 'not_found'];
                continue;
            }
            if ($action === 'delete') {
                if (!$asset->isAllowed('delete', $user)) {
                    $failed[] = ['id' => $id, 'reason' => 'permission'];
                } elseif (empty($data['force']) && $asset->getDependencies()->getRequiredByTotalCount() > 0) {
                    $failed[] = ['id' => $id, 'reason' => 'in_use'];
                } else {
                    $asset->delete();
                    $done++;
                }
                continue;
            }
            if ($action === 'tag') {
                if (!$asset->isAllowed('view', $user)) {
                    $failed[] = ['id' => $id, 'reason' => 'permission'];
                    continue;
                }
                foreach ($tags as $tag) {
                    Tag::addTagToElement('asset', $id, $tag);
                }
                $done++;
                continue;
            }
            try {
                if ($action === 'metadata') {
                    $this->may($asset, 'publish', $user);
                    $this->library->setMetadata($asset, $data['metadata']);
                    $asset->setUserModification($user->getId());
                } else {
                    $this->relocate($asset, ['parentId' => $target?->getId()], $user);
                }
                $asset->save();
                $done++;
            } catch (ValidationFailed $e) {
                $failed[] = ['id' => $id, 'reason' => 'invalid', 'message' => $e->getMessage()];
            } catch (AccessDeniedHttpException) {
                $failed[] = ['id' => $id, 'reason' => 'permission'];
            }
        }

        return $this->ok(['done' => $done, 'failed' => $failed]);
    }

    /** Public links to the asset; anyone who may see the asset sees its links. */
    #[Route('/asset-library/{id}/shares', name: 'catlyn_workspace_api_dam_shares', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function shares(int $id, Request $request): JsonResponse
    {
        $asset = $this->asset($id, $this->damUser($request), 'view');

        return $this->ok(['links' => array_map($this->shareOut(...), $this->shares->forAsset((int) $asset->getId())), 'expiry' => ShareLinks::EXPIRY]);
    }

    /** Body: {days: 1|7|30|90|365|null}. Needs the right to publish the asset. */
    #[Route('/asset-library/{id}/shares', name: 'catlyn_workspace_api_dam_share_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createShare(int $id, Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $asset = $this->asset($id, $user, 'publish');
        $days = $this->body($request)['days'] ?? null;
        $days = $days === null ? null : (int) $days;
        if (!in_array($days, ShareLinks::EXPIRY, true)) {
            return $this->invalid(new ValidationFailed(['days' => 'Choose one of the offered expiry periods.']));
        }

        return $this->ok(['link' => $this->shareOut($this->shares->create($asset, $user, $days))], Response::HTTP_CREATED);
    }

    #[Route('/asset-library/{id}/shares/{shareId}', name: 'catlyn_workspace_api_dam_share_delete', requirements: ['id' => '\d+', 'shareId' => '\d+'], methods: ['DELETE'])]
    public function deleteShare(int $id, int $shareId, Request $request): JsonResponse
    {
        $asset = $this->asset($id, $this->damUser($request), 'publish');
        if (!$this->shares->revoke((int) $asset->getId(), $shareId)) {
            throw new NotFoundHttpException('Link not found.');
        }

        return $this->ok(['deleted' => true]);
    }

    /** The custom metadata fields; canEdit tells whether this user may change them. */
    #[Route('/asset-library/fields', name: 'catlyn_workspace_api_dam_fields', methods: ['GET'])]
    public function metadataFields(Request $request): JsonResponse
    {
        $user = $this->damUser($request);

        return $this->ok([
            'fields' => $this->fields->all(),
            'types' => MetadataFields::TYPES,
            'assetTypes' => MetadataFields::ASSET_TYPES,
            'canEdit' => $user->isAllowed('asset_metadata'),
        ]);
    }

    /** Body: {name, type, group?, description?, options?, assetType?, required?}. */
    #[Route('/asset-library/fields', name: 'catlyn_workspace_api_dam_field_create', methods: ['POST'])]
    public function createField(Request $request): JsonResponse
    {
        return $this->saveField(null, $request);
    }

    #[Route('/asset-library/fields/{fieldId}', name: 'catlyn_workspace_api_dam_field_update', requirements: ['fieldId' => '[\w-]+'], methods: ['PUT'])]
    public function updateField(string $fieldId, Request $request): JsonResponse
    {
        return $this->saveField($fieldId, $request);
    }

    /** Values already on assets stay; they show as plain metadata without the definition. */
    #[Route('/asset-library/fields/{fieldId}', name: 'catlyn_workspace_api_dam_field_delete', requirements: ['fieldId' => '[\w-]+'], methods: ['DELETE'])]
    public function deleteField(string $fieldId, Request $request): JsonResponse
    {
        $this->mayEditFields($this->damUser($request));
        try {
            $this->fields->delete($fieldId);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage());
        }

        return $this->ok(['deleted' => true]);
    }

    private function saveField(?string $id, Request $request): JsonResponse
    {
        $this->mayEditFields($this->damUser($request));
        try {
            $field = $this->fields->save($id, $this->body($request));
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage());
        }

        return $this->ok(['field' => $field], $id === null ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function mayEditFields(User $user): void
    {
        if (!$user->isAllowed('asset_metadata')) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => 'asset_metadata']));
        }
    }

    private function shareOut(array $link): array
    {
        $link['url'] = $this->generateUrl('catlyn_workspace_share', ['token' => $link['token']], UrlGeneratorInterface::ABSOLUTE_URL);
        unset($link['token']);

        return $link;
    }

    /**
     * The folder a relative path names below $base, made as needed. Each part must be a valid
     * name; the user needs the right to create in every folder that gets a new sub folder.
     *
     * @throws ValidationFailed
     */
    private function subfolder(Asset\Folder $base, string $path, User $user): Asset\Folder
    {
        $parts = array_values(array_filter(explode('/', str_replace('\\', '/', $path)), static fn (string $p) => $p !== ''));
        if (count($parts) > 12) {
            throw new ValidationFailed(['path' => 'Folders can be at most 12 levels deep.']);
        }
        $folder = $base;
        foreach ($parts as $part) {
            $clean = ElementService::getValidKey(trim($part), 'asset');
            if ($clean === '' || $clean !== trim($part) || $part === '.' || $part === '..') {
                throw new ValidationFailed(['path' => $this->i18n->trans('"%name%" cannot be a folder name.', ['%name%' => $part])]);
            }
            $existing = Asset::getByPath(rtrim($folder->getRealFullPath(), '/') . '/' . $clean);
            if ($existing instanceof Asset\Folder) {
                $folder = $existing;
                continue;
            }
            if ($existing) {
                throw new ValidationFailed(['path' => $this->i18n->trans('A file named "%name%" is in the way of the folder.', ['%name%' => $clean])]);
            }
            $this->may($folder, 'create', $user);
            $folder = Asset\Service::createFolderByPath(rtrim($folder->getRealFullPath(), '/') . '/' . $clean);
        }
        $this->may($folder, 'create', $user);

        return $folder;
    }

    private function mayTag(User $user): void
    {
        if (!$user->isAllowed('tags_assignment')) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => 'tags_assignment']));
        }
    }

    /** @return list<Tag> */
    private function tagList(array $ids): array
    {
        $tags = [];
        foreach (array_unique(array_map('intval', $ids)) as $tagId) {
            $tag = Tag::getById($tagId);
            if (!$tag) {
                throw new ValidationFailed(['tags' => $this->i18n->trans('Unknown tag %tag%.', ['%tag%' => $tagId])]);
            }
            $tags[] = $tag;
        }

        return $tags;
    }

    private function damUser(Request $request): User
    {
        $user = $this->account($request);
        if (!$user->isAllowed(self::PERMISSION)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => self::PERMISSION]));
        }

        return $user;
    }

    private function folder(int $id, User $user, string $right): Asset\Folder
    {
        $folder = Asset::getById($id ?: 1);
        if (!$folder instanceof Asset\Folder) {
            throw new NotFoundHttpException('Folder not found.');
        }
        $this->may($folder, $right, $user);

        return $folder;
    }

    private function asset(int $id, User $user, string $right): Asset
    {
        $asset = Asset::getById($id);
        if (!$asset || $asset instanceof Asset\Folder) {
            throw new NotFoundHttpException('Asset not found.');
        }
        $this->may($asset, $right, $user);

        return $asset;
    }

    private function may(Asset $asset, string $right, User $user): void
    {
        if (!$asset->isAllowed($right, $user)) {
            // one sentence per right, so each language can word it
            $message = match ($right) {
                'list' => 'You may not list %path%.',
                'view' => 'You may not view %path%.',
                'create' => 'You may not create %path%.',
                'delete' => 'You may not delete %path%.',
                'publish' => 'You may not change %path%.',
                'versions' => 'You may not versions %path%.',
                'settings' => 'You may not settings %path%.',
                'rename' => 'You may not rename %path%.',
                default => 'You may not %right% %path%.',
            };
            throw new AccessDeniedHttpException($this->i18n->trans($message, ['%right%' => $right, '%path%' => $asset->getRealFullPath()]));
        }
    }

    /** Applies a new filename and parent folder from the body, with the rights each needs. */
    private function relocate(Asset $asset, array $data, User $user): void
    {
        $parent = $asset->getParent();
        if (isset($data['parentId']) && (int) $data['parentId'] !== $asset->getParentId()) {
            $this->may($asset, 'settings', $user);
            $parent = $this->folder((int) $data['parentId'], $user, 'create');
            if ($asset instanceof Asset\Folder && str_starts_with($parent->getRealFullPath() . '/', $asset->getRealFullPath() . '/')) {
                throw new ValidationFailed(['parentId' => 'A folder cannot move into itself.']);
            }
        }
        $name = $asset->getFilename();
        if (isset($data['filename']) || isset($data['name'])) {
            $this->may($asset, 'rename', $user);
            $name = (string) ($data['filename'] ?? $data['name']);
        }
        if (!$parent instanceof Asset\Folder) {
            return;
        }
        $name = $this->validName((string) $name, $parent, $asset);
        if ($parent->getId() !== $asset->getParentId()) {
            $asset->setParent($parent);
        }
        $asset->setFilename($name);
        if ($asset instanceof Asset\Folder) {
            $asset->save();
        }
    }

    private function validName(string $name, Asset\Folder $parent, ?Asset $self): string
    {
        $name = trim($name);
        $clean = ElementService::getValidKey($name, 'asset');
        if ($name === '' || $clean === '' || $clean !== $name) {
            throw new ValidationFailed(['name' => 'Use a name without slashes or control characters.']);
        }
        $existing = Asset::getByPath(rtrim($parent->getRealFullPath(), '/') . '/' . $name);
        if ($existing && $existing->getId() !== $self?->getId()) {
            throw new ValidationFailed(['name' => 'Something with this name is in the folder already.']);
        }

        return $name;
    }

    private function uploaded(Request $request): UploadedFile
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new ValidationFailed(['file' => 'No file uploaded.']);
        }
        if ($file->getSize() > $this->maxUploadMb * 1024 * 1024) {
            throw new ValidationFailed(['file' => $this->i18n->trans('Files can be at most %size% MB.', ['%size%' => $this->maxUploadMb])]);
        }

        return $file;
    }

    /** @return list<array{id: int, name: string}> */
    private function crumbs(Asset\Folder $folder): array
    {
        $out = [];
        for ($f = $folder; $f instanceof Asset\Folder; $f = $f->getParent()) {
            array_unshift($out, ['id' => (int) $f->getId(), 'name' => $f->getId() === 1 ? '' : (string) $f->getFilename()]);
            if ($f->getId() === 1) {
                break;
            }
        }

        return $out;
    }

    private function invalid(ValidationFailed $e): JsonResponse
    {
        return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
