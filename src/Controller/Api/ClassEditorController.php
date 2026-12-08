<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Db;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\ClassEditor\ClassBackups;
use Vezo\CatlynWorkspaceBundle\ClassEditor\ClassDocument;
use Vezo\CatlynWorkspaceBundle\ClassEditor\ClassEditor;
use Vezo\CatlynWorkspaceBundle\ClassEditor\ClassValidator;
use Vezo\CatlynWorkspaceBundle\ClassEditor\CustomLayouts;
use Vezo\CatlynWorkspaceBundle\ClassEditor\TypeCatalogue;
use Vezo\CatlynWorkspaceBundle\ClassEditor\TypeIcons;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/** The class editor: list, create, edit with diff and confirmation, preview, import/export, backups. */
class ClassEditorController extends AbstractApiController
{
    /** Catlyn's own permission for class definitions. */
    public const PERMISSION = 'classes';

    private const ICON_SETS = [
        'color' => '/bundles/catlynadmin/img/flat-color-icons',
        'object' => '/bundles/catlynadmin/img/object-icons',
        'material' => '/bundles/catlynadmin/img/material-icons',
    ];

    public function __construct(private ClassEditor $editor, private ClassBackups $backups, private TypeCatalogue $types, private CustomLayouts $layouts, private TypeIcons $icons, private ClassValidator $validator)
    {
    }

    #[Route('/class-editor/types', name: 'catlyn_workspace_api_class_editor_types', methods: ['GET'])]
    public function types(Request $request): JsonResponse
    {
        $this->editorUser($request);

        return $this->ok([
            'types' => array_values(array_map(fn (array $t) => $t + ['icon' => $this->icons->for($t['type'])], $this->types->all())),
            'classes' => array_map(static fn (ClassDefinition $c) => ['id' => (string) $c->getId(), 'name' => (string) $c->getName()], (new ClassDefinition\Listing())->load()),
            'encryption' => $this->validator->encryptionAvailable(),
            'choices' => self::choices(),
        ]);
    }

    /**
     * What some field settings pick from: quantity units, field collections and bricks
     * a field may hold, and predefined select option sets.
     *
     * @return array<string, list<array{id: string, label: string}>>
     */
    private static function choices(): array
    {
        $units = array_map(static fn (DataObject\QuantityValue\Unit $u) => ['id' => (string) $u->getId(), 'label' => trim($u->getAbbreviation() . ($u->getLongname() ? ' · ' . $u->getLongname() : ''))], (new DataObject\QuantityValue\Unit\Listing())->getUnits());
        $keys = static fn (array $defs) => array_values(array_map(static fn ($d) => ['id' => (string) $d->getKey(), 'label' => (string) ($d->getTitle() ?: $d->getKey())], $defs));
        $options = [];
        foreach ((new DataObject\SelectOptions\Config\Listing())->getSelectOptions() as $config) {
            $options[] = ['id' => $config->getId(), 'label' => $config->getId()];
        }

        return [
            'units' => $units,
            'fieldcollections' => $keys((new DataObject\Fieldcollection\Definition\Listing())->load()),
            'objectbricks' => $keys((new DataObject\Objectbrick\Definition\Listing())->load()),
            'selectOptions' => $options,
        ];
    }

    /** The icon sets of the classic admin, for class, panel and tab icons. */
    #[Route('/class-editor/icons', name: 'catlyn_workspace_api_class_editor_icons', methods: ['GET'])]
    public function icons(Request $request): JsonResponse
    {
        $this->editorUser($request);
        $root = $this->getParameter('kernel.project_dir') . '/public';
        $out = [];
        foreach (self::ICON_SETS as $set => $dir) {
            $files = glob($root . $dir . '/*.svg') ?: [];
            sort($files);
            $out[] = ['set' => $set, 'icons' => array_map(static fn (string $f) => $dir . '/' . basename($f), $files)];
        }

        return $this->ok(['sets' => $out]);
    }

    #[Route('/class-editor/classes', name: 'catlyn_workspace_api_class_editor_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->editorUser($request);
        $counts = array_map('intval', Db::get()->fetchAllKeyValue("SELECT classId, COUNT(*) FROM objects WHERE `type` IN ('object', 'variant') GROUP BY classId"));
        $out = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $out[] = $this->summary($class, $counts[(string) $class->getId()] ?? 0);
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $this->ok(['classes' => $out]);
    }

    #[Route('/class-editor/classes', name: 'catlyn_workspace_api_class_editor_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->editorUser($request);
        $data = $this->body($request);
        $name = trim((string) ($data['name'] ?? ''));
        $id = trim((string) ($data['id'] ?? '')) ?: $this->nextId();
        $title = trim((string) ($data['title'] ?? ''));
        try {
            if (is_array($data['document'] ?? null)) {
                // a classic export file: the class is built from it, a title typed here wins
                $doc = $data['document'];
                if ($title !== '') {
                    $doc['title'] = $title;
                }
                $class = $this->editor->createFrom($id, $name, $user, $doc);
            } else {
                $class = $this->editor->create($id, $name, $title, $user);
            }
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['class' => $this->document($class)], Response::HTTP_CREATED);
    }

    /** Deleted classes that can be brought back from the backup taken on delete. */
    #[Route('/class-editor/deleted', name: 'catlyn_workspace_api_class_editor_deleted', methods: ['GET'])]
    public function deleted(Request $request): JsonResponse
    {
        $this->editorUser($request);

        return $this->ok(['classes' => $this->backups->deleted()]);
    }

    /** Body: {name?}. Recreates the class with its old id when that is free; objects are not restored. */
    #[Route('/class-editor/deleted/{backup}/restore', name: 'catlyn_workspace_api_class_editor_restore_deleted', requirements: ['backup' => '\d+'], methods: ['POST'])]
    public function restoreDeleted(int $backup, Request $request): JsonResponse
    {
        $user = $this->editorUser($request);
        $row = $this->backups->deletedOne($backup) ?? throw new NotFoundHttpException('No deleted class with this backup.');
        $name = trim((string) ($this->body($request)['name'] ?? '')) ?: $row['name'];
        $id = ClassDefinition::getById($row['classId'], true) ? $this->nextId() : $row['classId'];
        try {
            $class = $this->editor->createFrom($id, $name, $user, $row['document']);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['class' => $this->document($class)], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/classes/{id}', name: 'catlyn_workspace_api_class_editor_get', methods: ['GET'])]
    public function get(string $id, Request $request): JsonResponse
    {
        $this->editorUser($request);

        return $this->ok(['class' => $this->document($this->target($id))]);
    }

    /** Validates a draft and lists what saving it would change. */
    #[Route('/class-editor/classes/{id}/plan', name: 'catlyn_workspace_api_class_editor_plan', methods: ['POST'])]
    public function plan(string $id, Request $request): JsonResponse
    {
        $this->editorUser($request);
        $data = $this->body($request);
        try {
            return $this->ok(['diff' => $this->editor->plan($this->target($id), $this->draft($data), $this->renames($data))]);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
    }

    #[Route('/class-editor/classes/{id}', name: 'catlyn_workspace_api_class_editor_save', methods: ['PUT'])]
    public function save(string $id, Request $request): JsonResponse
    {
        $user = $this->editorUser($request);
        $data = $this->body($request);
        $class = $this->target($id);
        $reason = in_array($data['reason'] ?? null, ['import', 'restore'], true) ? $data['reason'] : 'save';
        try {
            $diff = $this->editor->save($class, $this->draft($data), $user, array_map('strval', (array) ($data['confirm'] ?? [])), $this->renames($data), $reason);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['diff' => $diff, 'class' => $this->document($this->target($id))]);
    }

    /** Deleting removes every object of the class, so the client repeats the class name. */
    #[Route('/class-editor/classes/{id}', name: 'catlyn_workspace_api_class_editor_delete', methods: ['DELETE'])]
    public function delete(string $id, Request $request): JsonResponse
    {
        $user = $this->editorUser($request);
        $class = $this->target($id);
        $data = $this->body($request);
        if (($data['confirm'] ?? null) !== $class->getName()) {
            return $this->invalid(new ValidationFailed(['confirm' => 'Type the class name to confirm.']));
        }
        $this->editor->delete($class, $user);

        return $this->ok(['deleted' => true]);
    }

    #[Route('/class-editor/classes/{id}/preview', name: 'catlyn_workspace_api_class_editor_preview', methods: ['POST'])]
    public function preview(string $id, Request $request): JsonResponse
    {
        $this->editorUser($request);
        try {
            return $this->ok(['schema' => $this->editor->preview($this->target($id), $this->draft($this->body($request)))]);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
    }

    /** The classic export format, so the file imports in /admin and in other installs. */
    #[Route('/class-editor/classes/{id}/export', name: 'catlyn_workspace_api_class_editor_export', methods: ['GET'])]
    public function export(string $id, Request $request): Response
    {
        $this->editorUser($request);
        $class = $this->target($id);
        $response = new Response(ClassBackups::exportJson($class), 200, ['Content-Type' => 'application/json']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            'class_' . $class->getName() . '_export.json'
        ));

        return $response;
    }

    #[Route('/class-editor/classes/{id}/backups', name: 'catlyn_workspace_api_class_editor_backups', methods: ['GET'])]
    public function backups(string $id, Request $request): JsonResponse
    {
        $this->editorUser($request);

        return $this->ok(['backups' => $this->backups->list((string) $this->target($id)->getId())]);
    }

    #[Route('/class-editor/classes/{id}/backups/{backup}', name: 'catlyn_workspace_api_class_editor_backup', requirements: ['backup' => '\d+'], methods: ['GET'])]
    public function backup(string $id, int $backup, Request $request): JsonResponse
    {
        $this->editorUser($request);
        $doc = $this->backups->get((string) $this->target($id)->getId(), $backup);
        if ($doc === null) {
            throw new NotFoundHttpException('Backup not found.');
        }

        return $this->ok(['document' => $doc]);
    }

    #[Route('/class-editor/classes/{id}/layouts', name: 'catlyn_workspace_api_class_editor_layouts', methods: ['GET'])]
    public function layouts(string $id, Request $request): JsonResponse
    {
        $this->editorUser($request);

        return $this->ok(['layouts' => $this->layouts->list($this->target($id))]);
    }

    #[Route('/class-editor/classes/{id}/layouts', name: 'catlyn_workspace_api_class_editor_layout_create', methods: ['POST'])]
    public function createLayout(string $id, Request $request): JsonResponse
    {
        $user = $this->editorUser($request);
        $data = $this->body($request);
        try {
            $layout = $this->layouts->create(
                $this->target($id),
                (string) ($data['name'] ?? ''),
                (string) ($data['description'] ?? ''),
                isset($data['from']) ? (string) $data['from'] : null,
                $user,
                isset($data['id']) && $data['id'] !== '' ? (string) $data['id'] : null,
            );
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['layout' => $this->layouts->document($layout)], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/classes/{id}/layouts/{layout}', name: 'catlyn_workspace_api_class_editor_layout_get', methods: ['GET'])]
    public function getLayout(string $id, string $layout, Request $request): JsonResponse
    {
        $this->editorUser($request);
        $class = $this->target($id);

        return $this->ok(['layout' => $this->layouts->document($this->targetLayout($class, $layout))]);
    }

    #[Route('/class-editor/classes/{id}/layouts/{layout}', name: 'catlyn_workspace_api_class_editor_layout_save', methods: ['PUT'])]
    public function saveLayout(string $id, string $layout, Request $request): JsonResponse
    {
        $user = $this->editorUser($request);
        $class = $this->target($id);
        try {
            $saved = $this->layouts->save($class, $this->targetLayout($class, $layout), $this->body($request), $user);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['layout' => $this->layouts->document($saved)]);
    }

    #[Route('/class-editor/classes/{id}/layouts/{layout}', name: 'catlyn_workspace_api_class_editor_layout_delete', methods: ['DELETE'])]
    public function deleteLayout(string $id, string $layout, Request $request): JsonResponse
    {
        $this->editorUser($request);
        $class = $this->target($id);
        try {
            $this->layouts->delete($this->targetLayout($class, $layout));
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['deleted' => true]);
    }

    private function targetLayout(ClassDefinition $class, string $id): ClassDefinition\CustomLayout
    {
        return $this->layouts->get($class, $id) ?? throw new NotFoundHttpException('Layout not found.');
    }

    private function editorUser(Request $request): User
    {
        $user = $this->account($request);
        if (!$user->isAllowed(self::PERMISSION)) {
            throw new AccessDeniedHttpException(sprintf('Missing permission "%s".', self::PERMISSION));
        }

        return $user;
    }

    private function target(string $id): ClassDefinition
    {
        $class = ClassDefinition::getById($id);
        if (!$class) {
            throw new NotFoundHttpException('Class not found.');
        }

        return $class;
    }

    private function document(ClassDefinition $class): array
    {
        return ['document' => ClassDocument::export($class), 'writable' => $class->isWritable()];
    }

    private function summary(ClassDefinition $class, int $objects): array
    {
        return [
            'id' => (string) $class->getId(),
            'name' => (string) $class->getName(),
            'title' => (string) $class->getTitle(),
            'group' => (string) $class->getGroup(),
            'icon' => $class->getIcon() ?: null,
            'fields' => count(ClassDocument::fields(ClassDocument::export($class)['layoutDefinitions'] ?? null)),
            'objects' => $objects,
            'modificationDate' => (int) $class->getModificationDate(),
            'writable' => $class->isWritable(),
        ];
    }

    private function draft(array $data): array
    {
        if (!is_array($data['document'] ?? null)) {
            throw new ValidationFailed(['_' => 'The class document is missing.']);
        }

        return $data['document'];
    }

    /** @return array<string, string> */
    private function renames(array $data): array
    {
        $out = [];
        foreach ((array) ($data['renames'] ?? []) as $to => $from) {
            if (is_string($to) && is_string($from)) {
                $out[$to] = $from;
            }
        }

        return $out;
    }

    private function nextId(): string
    {
        // the same numbering ClassDefinition::save() uses when no ID is given
        return (string) (((int) Db::get()->fetchOne('SELECT MAX(CAST(id AS SIGNED)) FROM classes')) + 1);
    }

    private function invalid(ValidationFailed $e): JsonResponse
    {
        return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
