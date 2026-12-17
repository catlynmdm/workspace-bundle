<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject\SelectOptions\Config;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\ClassEditor\SelectOptionSets;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/** Select options in the class editor; needs Catlyn's own permission of that name. */
class SelectOptionsController extends AbstractApiController
{
    public const PERMISSION = 'selectoptions';

    public function __construct(private SelectOptionSets $sets)
    {
    }

    #[Route('/class-editor/selectoptions', name: 'catlyn_workspace_api_selectoptions_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        // select fields in classes, field collections, bricks and stores pick from this list
        $account = $this->account($request);
        if (!array_filter([self::PERMISSION, 'classes', 'fieldcollections', 'objectbricks', 'classificationstore'], $account->isAllowed(...))) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => self::PERMISSION]));
        }

        return $this->ok(['selectOptions' => $this->sets->list(), 'provider' => SelectOptionSets::PROVIDER]);
    }

    #[Route('/class-editor/selectoptions', name: 'catlyn_workspace_api_selectoptions_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->editor($request);
        $data = $this->body($request);

        return $this->run(fn () => ['selectOptions' => $this->sets->document($this->sets->create(trim((string) ($data['id'] ?? '')), trim((string) ($data['group'] ?? ''))))], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/selectoptions/{id}', name: 'catlyn_workspace_api_selectoptions_get', methods: ['GET'])]
    public function get(string $id, Request $request): JsonResponse
    {
        $this->editor($request);

        return $this->ok(['selectOptions' => $this->sets->document($this->target($id))]);
    }

    #[Route('/class-editor/selectoptions/{id}', name: 'catlyn_workspace_api_selectoptions_save', methods: ['PUT'])]
    public function save(string $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $config = $this->target($id);
        $data = $this->body($request);

        return $this->run(fn () => ['selectOptions' => $this->sets->document($this->sets->save($config, $data))]);
    }

    #[Route('/class-editor/selectoptions/{id}', name: 'catlyn_workspace_api_selectoptions_delete', methods: ['DELETE'])]
    public function delete(string $id, Request $request): JsonResponse
    {
        $this->editor($request);
        $config = $this->target($id);

        return $this->run(function () use ($config, $id) {
            $this->sets->delete($config);

            return ['deleted' => $id];
        });
    }

    private function target(string $id): Config
    {
        return $this->sets->get($id) ?? throw new NotFoundHttpException('No such select options.');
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
