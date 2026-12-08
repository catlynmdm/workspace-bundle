<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\Asset;
use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\Element\Tag;
use Catlyn\Model\User;
use Catlyn\Model\Version;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Asset\AssetLibrary;
use Vezo\CatlynWorkspaceBundle\Asset\ChunkedUploads;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/**
 * The asset library (DAM): folders, browsing with search and type filter, upload,
 * metadata, rename, move, replace, delete and bulk actions, with asset workspace rights.
 */
class AssetLibraryController extends AbstractApiController
{
    public const PERMISSION = 'assets';

    /** Most files one ZIP download takes. */
    private const ZIP_MAX_FILES = 500;

    public function __construct(private AssetLibrary $library, private int $maxUploadMb, private ChunkedUploads $uploads)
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

    /** Query: folder (id, default the root), deep (0/1), q, type, offset, limit, sort (name, date, type), desc. */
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
        $probe = new Asset();
        $probe->setParent($folder);
        $probe->setFilename(ElementService::getValidKey($file->getClientOriginalName(), 'asset') ?: 'upload');
        $asset = Asset::create($folder->getId(), [
            'filename' => Asset\Service::getUniqueKey($probe),
            'sourcePath' => $file->getPathname(),
            'userOwner' => $user->getId(),
            'userModification' => $user->getId(),
        ]);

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
            return $this->ok(['error' => 'in_use', 'message' => sprintf('%s is used by %d elements.', $asset->getFilename(), $used), 'usage' => $used], Response::HTTP_CONFLICT);
        }
        $asset->delete();

        return $this->ok(['deleted' => true]);
    }

    /** Body: {name, size, folderId}. Starts an upload that arrives in parts of chunkSize bytes. */
    #[Route('/asset-library/uploads', name: 'catlyn_workspace_api_dam_upload_start', methods: ['POST'])]
    public function startUpload(Request $request): JsonResponse
    {
        $user = $this->damUser($request);
        $data = $this->body($request);
        $folder = $this->folder((int) ($data['folderId'] ?? 1), $user, 'create');
        $name = trim((string) ($data['name'] ?? ''));
        $size = (int) ($data['size'] ?? -1);
        $errors = [];
        if ($name === '' || (ElementService::getValidKey($name, 'asset') ?: '') === '') {
            $errors['name'] = 'The file needs a name.';
        }
        if ($size < 0 || $size > $this->maxUploadMb * 1024 * 1024) {
            $errors['size'] = sprintf('Files can be at most %d MB.', $this->maxUploadMb);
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
                return $this->ok(['error' => 'duplicate', 'message' => sprintf('%s is in the library already.', $meta['name']), 'duplicates' => $same], Response::HTTP_CONFLICT);
            }
        }
        $probe = new Asset();
        $probe->setParent($folder);
        $probe->setFilename(ElementService::getValidKey($meta['name'], 'asset') ?: 'upload');
        try {
            $asset = Asset::create($folder->getId(), [
                'filename' => Asset\Service::getUniqueKey($probe),
                'sourcePath' => $file,
                'userOwner' => $user->getId(),
                'userModification' => $user->getId(),
            ]);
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

    /** Query: ids=1,2,3. The files the user may see, in one ZIP; same names get a number. */
    #[Route('/asset-library/zip', name: 'catlyn_workspace_api_dam_zip', methods: ['GET'])]
    public function zip(Request $request): Response
    {
        $user = $this->damUser($request);
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $request->query->get('ids', '')))))), 0, self::ZIP_MAX_FILES);
        $assets = array_values(array_filter(array_map(static fn (int $id) => Asset::getById($id), $ids),
            static fn (?Asset $a) => $a && !$a instanceof Asset\Folder && $a->isAllowed('view', $user)));
        if (!$assets) {
            throw new NotFoundHttpException('No files to download.');
        }
        $path = tempnam(sys_get_temp_dir(), 'catlyn-zip');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $names = [];
        $tmp = [];
        foreach ($assets as $asset) {
            $name = (string) $asset->getFilename();
            $base = pathinfo($name, PATHINFO_FILENAME);
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            for ($n = 2; isset($names[strtolower($name)]); $n++) {
                $name = $base . '-' . $n . ($ext !== '' ? '.' . $ext : '');
            }
            $names[strtolower($name)] = true;
            $tmp[] = $local = $asset->getTemporaryFile();
            $zip->addFile($local, $name);
        }
        $zip->close();
        foreach ($tmp as $file) {
            @unlink($file);
        }

        $response = new StreamedResponse(static function () use ($path): void {
            readfile($path);
            @unlink($path);
        });
        $response->headers->set('Content-Type', 'application/zip');
        $response->headers->set('Content-Length', (string) filesize($path));
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'assets.zip'));

        return $response;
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
            throw new AccessDeniedHttpException('Missing permission "tags_configuration".');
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

    private function mayTag(User $user): void
    {
        if (!$user->isAllowed('tags_assignment')) {
            throw new AccessDeniedHttpException('Missing permission "tags_assignment".');
        }
    }

    /** @return list<Tag> */
    private function tagList(array $ids): array
    {
        $tags = [];
        foreach (array_unique(array_map('intval', $ids)) as $tagId) {
            $tag = Tag::getById($tagId);
            if (!$tag) {
                throw new ValidationFailed(['tags' => "Unknown tag $tagId."]);
            }
            $tags[] = $tag;
        }

        return $tags;
    }

    private function damUser(Request $request): User
    {
        $user = $this->account($request);
        if (!$user->isAllowed(self::PERMISSION)) {
            throw new AccessDeniedHttpException(sprintf('Missing permission "%s".', self::PERMISSION));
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
            throw new AccessDeniedHttpException(sprintf('You may not %s %s.', $right === 'publish' ? 'change' : $right, $asset->getRealFullPath()));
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
            throw new ValidationFailed(['file' => sprintf('Files can be at most %d MB.', $this->maxUploadMb)]);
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
