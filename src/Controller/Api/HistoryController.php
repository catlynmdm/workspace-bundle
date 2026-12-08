<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectPresenter;
use Vezo\CatlynWorkspaceBundle\Version\VersionService;
use Vezo\CatlynWorkspaceBundle\Workflow\WorkflowService;

/**
 * Workflow state and version history of one object.
 */
class HistoryController extends AbstractApiController
{
    public function __construct(
        private WorkflowService $workflows,
        private VersionService $versions,
        private ObjectPresenter $presenter,
    ) {
    }

    #[Route('/objects/{id}/workflow', name: 'catlyn_workspace_api_workflow', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function workflow(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);

        return $this->ok(['workflows' => $this->workflows->describe($object, $object->isAllowed('save', $user))]);
    }

    /** Body: {note?}. Applies the transition and saves the object like the classic admin. */
    #[Route('/objects/{id}/workflow/{workflow}/{transition}', name: 'catlyn_workspace_api_workflow_apply', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function transition(int $id, string $workflow, string $transition, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);
        if (!$object->isAllowed('save', $user)) {
            throw new AccessDeniedHttpException('You cannot change this object.');
        }
        $note = mb_substr(trim((string) ($this->body($request)['note'] ?? '')), 0, 2000);

        try {
            $this->workflows->apply($object, $workflow, $transition, $note);
        } catch (\InvalidArgumentException $e) {
            return $this->ok(['error' => 422, 'message' => $e->getMessage()], 422);
        } catch (\Catlyn\Model\Element\ValidationException $e) {
            return $this->ok(['error' => 422, 'message' => $e->getMessage()], 422);
        }

        return $this->ok(['workflows' => $this->workflows->describe($object, true)]);
    }

    #[Route('/classes/{class}/workflows', name: 'catlyn_workspace_api_class_workflows', methods: ['GET'])]
    public function classWorkflows(string $class, Request $request): JsonResponse
    {
        $this->guard($request);
        $schema = $this->schemaFor($class);

        return $this->ok(['workflows' => $this->workflows->forClass($schema['class']['name'])]);
    }

    #[Route('/objects/{id}/versions', name: 'catlyn_workspace_api_versions', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function versions(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);
        $this->denyVersions($object, $user);

        return $this->ok(['versions' => $this->versions->list($object), 'current' => $object->getVersionCount()]);
    }

    /** ?from=<version id>&to=<version id> (to defaults to the current object). */
    #[Route('/objects/{id}/versions/diff', name: 'catlyn_workspace_api_versions_diff', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function diff(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);
        $this->denyVersions($object, $user);

        $from = $this->versions->find($object, $request->query->getInt('from'));
        $toId = $request->query->getInt('to');
        $to = $toId ? $this->versions->find($object, $toId) : null;
        if (!$from || ($toId && !$to)) {
            throw new NotFoundHttpException('Version not found.');
        }
        $ctx = $this->presenter->context($object, $user, $request->query->get('locale'));

        return $this->ok(['changes' => $this->versions->diff($ctx, $from, $to)]);
    }

    private function denyVersions(\Catlyn\Model\DataObject\Concrete $object, \Catlyn\Model\User $user): void
    {
        if (!$object->isAllowed('versions', $user)) {
            throw new AccessDeniedHttpException('You cannot see the versions of this object.');
        }
    }
}
