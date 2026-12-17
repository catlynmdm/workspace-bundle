<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\ClassEditor\ClassificationStores;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/** Classification stores in the class editor: stores, keys, groups and collections. */
class ClassificationStoreController extends AbstractApiController
{
    /** Catlyn's own permission for classification stores. */
    public const PERMISSION = 'classificationstore';

    public function __construct(private ClassificationStores $stores)
    {
    }

    #[Route('/class-editor/stores', name: 'catlyn_workspace_api_stores_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->editor($request);

        return $this->ok(['stores' => $this->stores->stores()]);
    }

    #[Route('/class-editor/stores', name: 'catlyn_workspace_api_stores_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->editor($request);
        $data = $this->body($request);

        return $this->run(fn () => ['store' => ['id' => $this->stores->saveStore(null, (string) ($data['name'] ?? ''), (string) ($data['description'] ?? ''))->getId()]], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/stores/{id}', name: 'catlyn_workspace_api_stores_save', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function save(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $data = $this->body($request);
        $store = $this->stores->store($id);

        return $this->run(fn () => ['store' => ['id' => $this->stores->saveStore($store, (string) ($data['name'] ?? ''), (string) ($data['description'] ?? ''))->getId()]]);
    }

    #[Route('/class-editor/stores/{id}', name: 'catlyn_workspace_api_stores_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $store = $this->stores->store($id);
        $confirm = (string) ($this->body($request)['confirm'] ?? '');

        return $this->run(function () use ($store, $id, $confirm) {
            $this->stores->deleteStore($store, $confirm);

            return ['deleted' => $id];
        });
    }

    #[Route('/class-editor/stores/{id}/keys', name: 'catlyn_workspace_api_stores_keys', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function keys(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->store($id);
        $q = $request->query;

        return $this->ok($this->stores->keys($id, trim((string) $q->get('q', '')), $q->getBoolean('disabled'), $q->getInt('offset'), $q->getInt('limit', 50)));
    }

    #[Route('/class-editor/stores/{id}/keys', name: 'catlyn_workspace_api_stores_key_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createKey(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $data = $this->body($request);

        return $this->run(fn () => ['key' => $this->stores->keyDocument($this->stores->createKey($id, trim((string) ($data['name'] ?? '')), (string) ($data['type'] ?? 'input')))], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/stores/{id}/keys/{key}', name: 'catlyn_workspace_api_stores_key_get', requirements: ['id' => '\d+', 'key' => '\d+'], methods: ['GET'])]
    public function getKey(int $id, int $key, Request $request): JsonResponse
    {
        $this->editor($request);

        return $this->ok(['key' => $this->stores->keyDocument($this->inStore($id, $this->stores->key($key)))]);
    }

    /** Keys are never deleted, only disabled, as in the classic admin: stored values keep their meaning. */
    #[Route('/class-editor/stores/{id}/keys/{key}', name: 'catlyn_workspace_api_stores_key_save', requirements: ['id' => '\d+', 'key' => '\d+'], methods: ['PUT'])]
    public function saveKey(int $id, int $key, Request $request): JsonResponse
    {
        $this->editor($request);
        $config = $this->inStore($id, $this->stores->key($key));
        $data = $this->body($request);

        return $this->run(fn () => ['key' => $this->stores->keyDocument($this->stores->saveKey($config, $data))]);
    }

    #[Route('/class-editor/stores/{id}/keys/{key}', name: 'catlyn_workspace_api_stores_key_delete', requirements: ['id' => '\d+', 'key' => '\d+'], methods: ['DELETE'])]
    public function deleteKey(int $id, int $key, Request $request): JsonResponse
    {
        $this->editor($request);
        $config = $this->inStore($id, $this->stores->key($key));
        $confirm = (string) ($this->body($request)['confirm'] ?? '');

        return $this->run(fn () => ['deleted' => $key, 'values' => $this->stores->deleteKey($config, $confirm)]);
    }

    #[Route('/class-editor/stores/{id}/groups', name: 'catlyn_workspace_api_stores_groups', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function groups(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->store($id);

        return $this->ok(['groups' => $this->stores->groups($id)]);
    }

    #[Route('/class-editor/stores/{id}/groups', name: 'catlyn_workspace_api_stores_group_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createGroup(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->store($id);
        $data = $this->body($request);

        return $this->run(fn () => ['group' => $this->stores->groupDocument($this->stores->saveGroup($id, null, (string) ($data['name'] ?? ''), (string) ($data['description'] ?? ''), null))], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/stores/{id}/groups/{group}', name: 'catlyn_workspace_api_stores_group_get', requirements: ['id' => '\d+', 'group' => '\d+'], methods: ['GET'])]
    public function getGroup(int $id, int $group, Request $request): JsonResponse
    {
        $this->editor($request);

        return $this->ok(['group' => $this->stores->groupDocument($this->inStore($id, $this->stores->group($group)))]);
    }

    #[Route('/class-editor/stores/{id}/groups/{group}', name: 'catlyn_workspace_api_stores_group_save', requirements: ['id' => '\d+', 'group' => '\d+'], methods: ['PUT'])]
    public function saveGroup(int $id, int $group, Request $request): JsonResponse
    {
        $this->editor($request);
        $config = $this->inStore($id, $this->stores->group($group));
        $data = $this->body($request);
        $keys = is_array($data['keys'] ?? null) ? array_values(array_filter($data['keys'], 'is_array')) : null;

        return $this->run(fn () => ['group' => $this->stores->groupDocument($this->stores->saveGroup($id, $config, (string) ($data['name'] ?? $config->getName()), (string) ($data['description'] ?? ''), $keys))]);
    }

    #[Route('/class-editor/stores/{id}/groups/{group}', name: 'catlyn_workspace_api_stores_group_delete', requirements: ['id' => '\d+', 'group' => '\d+'], methods: ['DELETE'])]
    public function deleteGroup(int $id, int $group, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->deleteGroup($this->inStore($id, $this->stores->group($group)));

        return $this->ok(['deleted' => $group]);
    }

    #[Route('/class-editor/stores/{id}/collections', name: 'catlyn_workspace_api_stores_collections', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function collections(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->store($id);

        return $this->ok(['collections' => $this->stores->collections($id)]);
    }

    #[Route('/class-editor/stores/{id}/collections', name: 'catlyn_workspace_api_stores_collection_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createCollection(int $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->store($id);
        $data = $this->body($request);

        return $this->run(fn () => ['collection' => $this->stores->collectionDocument($this->stores->saveCollection($id, null, (string) ($data['name'] ?? ''), (string) ($data['description'] ?? ''), null))], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/stores/{id}/collections/{collection}', name: 'catlyn_workspace_api_stores_collection_get', requirements: ['id' => '\d+', 'collection' => '\d+'], methods: ['GET'])]
    public function getCollection(int $id, int $collection, Request $request): JsonResponse
    {
        $this->editor($request);

        return $this->ok(['collection' => $this->stores->collectionDocument($this->inStore($id, $this->stores->collection($collection)))]);
    }

    #[Route('/class-editor/stores/{id}/collections/{collection}', name: 'catlyn_workspace_api_stores_collection_save', requirements: ['id' => '\d+', 'collection' => '\d+'], methods: ['PUT'])]
    public function saveCollection(int $id, int $collection, Request $request): JsonResponse
    {
        $this->editor($request);
        $config = $this->inStore($id, $this->stores->collection($collection));
        $data = $this->body($request);
        $groups = is_array($data['groups'] ?? null) ? array_map('intval', $data['groups']) : null;

        return $this->run(fn () => ['collection' => $this->stores->collectionDocument($this->stores->saveCollection($id, $config, (string) ($data['name'] ?? $config->getName()), (string) ($data['description'] ?? ''), $groups))]);
    }

    #[Route('/class-editor/stores/{id}/collections/{collection}', name: 'catlyn_workspace_api_stores_collection_delete', requirements: ['id' => '\d+', 'collection' => '\d+'], methods: ['DELETE'])]
    public function deleteCollection(int $id, int $collection, Request $request): JsonResponse
    {
        $this->editor($request);
        $this->stores->deleteCollection($this->inStore($id, $this->stores->collection($collection)));

        return $this->ok(['deleted' => $collection]);
    }

    /**
     * @template T of object
     *
     * @param T $config
     *
     * @return T
     */
    private function inStore(int $storeId, object $config): object
    {
        if (!method_exists($config, 'getStoreId') || $config->getStoreId() !== $storeId) {
            throw new NotFoundHttpException('Not in this store.');
        }

        return $config;
    }

    private function run(callable $action, int $status = Response::HTTP_OK): JsonResponse
    {
        try {
            return $this->ok($action(), $status);
        } catch (ValidationFailed $e) {
            return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function editor(Request $request): void
    {
        if (!$this->account($request)->isAllowed(self::PERMISSION)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => self::PERMISSION]));
        }
    }
}
