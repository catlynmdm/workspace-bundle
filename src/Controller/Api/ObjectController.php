<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectPresenter;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectWriter;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/**
 * Read, edit and create objects for the detail, edit and create pages.
 */
class ObjectController extends AbstractApiController
{
    public function __construct(
        private ObjectPresenter $presenter,
        private ObjectWriter $writer,
    ) {
    }

    #[Route('/objects/{id}', name: 'catlyn_workspace_api_object', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);
        $ctx = $this->presenter->context($object, $user, $request->query->get('locale'), $request->query->get('layout'));

        return $this->ok($this->presenter->present($ctx));
    }

    /** Body: {values, locale, layout, modificationDate, published?, note?}. */
    #[Route('/objects/{id}', name: 'catlyn_workspace_api_object_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);
        $data = $this->body($request);
        $ctx = $this->presenter->context($object, $user, $data['locale'] ?? null, isset($data['layout']) ? (string) $data['layout'] : null);

        if (!$ctx->permissions['save']) {
            throw new AccessDeniedHttpException('You cannot save this object.');
        }
        // someone else saved in the meantime: let the user reload instead of overwriting
        $seen = (int) ($data['modificationDate'] ?? 0);
        if ($seen && $object->getModificationDate() > $seen) {
            return $this->ok([
                'error' => 409,
                'message' => 'This object was changed by someone else since you opened it.',
                'modificationDate' => $object->getModificationDate(),
            ], 409);
        }

        try {
            $this->writer->apply($ctx, (array) ($data['values'] ?? []));
            if (array_key_exists('published', $data)) {
                $this->setPublished($object, (bool) $data['published'], $ctx->permissions);
            }
            $this->writer->save($object, $user, $this->note($data, 'Edited in workspace'));
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok($this->presenter->present($this->presenter->context(
            DataObject\Concrete::getById($id, ['force' => true]), $user, $ctx->locale, $ctx->layoutId
        )));
    }

    /** Blank form for a new object: layout, permissions and the folder it would go into. */
    #[Route('/classes/{class}/new', name: 'catlyn_workspace_api_object_new', methods: ['GET'])]
    public function blank(string $class, Request $request, Connection $db): JsonResponse
    {
        $user = $this->guard($request);
        $definition = $this->classFor($class);
        $parent = $this->parentFor($request->query->getInt('parentId'), $definition, $db);
        $object = $this->writer->create($definition->getName(), $parent, 'new', $user);

        $payload = $this->presenter->present($this->presenter->context($object, $user, $request->query->get('locale'), $request->query->get('layout')));
        $payload['parent'] = ['id' => $parent->getId(), 'path' => $parent->getRealFullPath()];

        return $this->ok($payload);
    }

    /** Body: {parentId, key, values, locale, layout}. New objects start unpublished. */
    #[Route('/classes/{class}/objects', name: 'catlyn_workspace_api_object_create', methods: ['POST'])]
    public function create(string $class, Request $request, Connection $db): JsonResponse
    {
        $user = $this->guard($request);
        $definition = $this->classFor($class);
        $data = $this->body($request);
        $parent = $this->parentFor((int) ($data['parentId'] ?? 0), $definition, $db);
        if (!$parent->isAllowed('create', $user)) {
            throw new AccessDeniedHttpException('You cannot create objects in this folder.');
        }

        try {
            $object = $this->writer->create($definition->getName(), $parent, (string) ($data['key'] ?? ''), $user);
            $ctx = $this->presenter->context($object, $user, $data['locale'] ?? null, isset($data['layout']) ? (string) $data['layout'] : null);
            $this->writer->apply($ctx, (array) ($data['values'] ?? []));
            $this->writer->save($object, $user, $this->note($data, 'Created in workspace'));
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok($this->presenter->present($this->presenter->context(
            DataObject\Concrete::getById($object->getId(), ['force' => true]), $user, $ctx->locale, $ctx->layoutId
        )), 201);
    }

    /** Object folders the user may create objects in, for the "save in" picker. */
    #[Route('/folders', name: 'catlyn_workspace_api_folders', methods: ['GET'])]
    public function folders(Request $request, Connection $db): JsonResponse
    {
        $user = $this->guard($request);
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        $rows = $db->fetchAllAssociative(
            "SELECT id FROM objects WHERE type = 'folder' AND LOWER(CONCAT(path, `key`)) LIKE ? ORDER BY path, `key` LIMIT 50",
            ['%' . addcslashes($q, '\\%_') . '%']
        );
        $out = [];
        foreach ($rows as $row) {
            $folder = DataObject::getById((int) $row['id']);
            if ($folder && $folder->isAllowed('create', $user)) {
                $out[] = ['id' => $folder->getId(), 'path' => $folder->getRealFullPath()];
            }
        }

        return $this->ok(['folders' => $out]);
    }

    private function classFor(string $class): ClassDefinition
    {
        $definition = ClassDefinition::getByName($class) ?? ClassDefinition::getById($class);
        if (!$definition) {
            throw new NotFoundHttpException($this->i18n->trans('Unknown class "%class%".', ['%class%' => $class]));
        }

        return $definition;
    }

    /** Requested folder, else the folder of the most recently changed object of the class, else root. */
    private function parentFor(int $parentId, ClassDefinition $class, Connection $db): DataObject\AbstractObject
    {
        if ($parentId) {
            $parent = DataObject::getById($parentId);
            if (!$parent) {
                throw new NotFoundHttpException('Folder not found.');
            }

            return $parent;
        }
        $recent = $db->fetchOne(
            "SELECT parentId FROM objects WHERE classId = ? AND type = 'object' ORDER BY modificationDate DESC LIMIT 1",
            [$class->getId()]
        );

        return ($recent ? DataObject::getById((int) $recent) : null) ?? DataObject::getById(1);
    }

    private function setPublished(Concrete $object, bool $published, array $permissions): void
    {
        if ($published === $object->getPublished()) {
            return;
        }
        if (!$permissions[$published ? 'publish' : 'unpublish']) {
            throw new AccessDeniedHttpException($published ? 'You cannot publish this object.' : 'You cannot unpublish this object.');
        }
        $object->setPublished($published);
    }

    private function note(array $data, string $default): string
    {
        $note = trim((string) ($data['note'] ?? ''));

        return mb_substr($note !== '' ? $note : $default, 0, 250);
    }

    private function invalid(ValidationFailed $e): JsonResponse
    {
        return $this->ok(['error' => 422, 'message' => $e->getMessage(), 'errors' => $e->errors], 422);
    }
}
