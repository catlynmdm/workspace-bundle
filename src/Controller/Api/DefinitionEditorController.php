<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data\Objectbricks;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\ClassEditor\Definitions;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

/**
 * Field collections and object bricks in the class editor. Each kind needs Catlyn's
 * own permission of the same name, as in the classic admin.
 */
class DefinitionEditorController extends AbstractApiController
{
    private const KIND = 'fieldcollections|objectbricks';

    public function __construct(private Definitions $definitions)
    {
    }

    #[Route('/class-editor/{kind}', name: 'catlyn_workspace_api_definitions_list', requirements: ['kind' => self::KIND], methods: ['GET'])]
    public function list(string $kind, Request $request): JsonResponse
    {
        $this->editor($request, $kind);
        $out = ['definitions' => $this->definitions->list($kind)];
        if ($kind === 'objectbricks') {
            $out['targets'] = self::brickTargets();
        }

        return $this->ok($out);
    }

    #[Route('/class-editor/{kind}', name: 'catlyn_workspace_api_definitions_create', requirements: ['kind' => self::KIND], methods: ['POST'])]
    public function create(string $kind, Request $request): JsonResponse
    {
        $this->editor($request, $kind);
        $data = $this->body($request);
        try {
            $def = $this->definitions->create($kind, trim((string) ($data['key'] ?? '')), trim((string) ($data['title'] ?? '')), trim((string) ($data['group'] ?? '')));
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }
        // a classic export file: the new definition is built from it, or not kept at all
        if (is_array($data['document'] ?? null)) {
            $doc = $data['document'];
            foreach (['title', 'group'] as $k) {
                if (trim((string) ($data[$k] ?? '')) !== '') {
                    $doc[$k] = trim((string) $data[$k]);
                }
            }
            try {
                $this->definitions->save($def, $doc, []);
            } catch (\Throwable $e) {
                $this->definitions->delete($def);
                if ($e instanceof ValidationFailed) {
                    return $this->invalid($e);
                }
                throw $e;
            }
            $def = $this->target($kind, $def->getKey());
        }

        return $this->ok(['definition' => $this->definitions->document($def)], Response::HTTP_CREATED);
    }

    #[Route('/class-editor/{kind}/{key}', name: 'catlyn_workspace_api_definitions_get', requirements: ['kind' => self::KIND], methods: ['GET'])]
    public function get(string $kind, string $key, Request $request): JsonResponse
    {
        $this->editor($request, $kind);

        return $this->ok(['definition' => $this->definitions->document($this->target($kind, $key))]);
    }

    #[Route('/class-editor/{kind}/{key}', name: 'catlyn_workspace_api_definitions_save', requirements: ['kind' => self::KIND], methods: ['PUT'])]
    public function save(string $kind, string $key, Request $request): JsonResponse
    {
        $this->editor($request, $kind);
        $data = $this->body($request);
        $def = $this->target($kind, $key);
        try {
            $removed = $this->definitions->save($def, is_array($data['document'] ?? null) ? $data['document'] : [], array_map('strval', (array) ($data['confirm'] ?? [])));
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['removed' => $removed, 'definition' => $this->definitions->document($this->target($kind, $key))]);
    }

    /** Deleting drops the stored values everywhere, so the client repeats the key. */
    #[Route('/class-editor/{kind}/{key}', name: 'catlyn_workspace_api_definitions_delete', requirements: ['kind' => self::KIND], methods: ['DELETE'])]
    public function delete(string $kind, string $key, Request $request): JsonResponse
    {
        $this->editor($request, $kind);
        $def = $this->target($kind, $key);
        if (($this->body($request)['confirm'] ?? null) !== $def->getKey()) {
            return $this->invalid(new ValidationFailed(['confirm' => 'Type the key to confirm.']));
        }
        try {
            $this->definitions->delete($def);
        } catch (ValidationFailed $e) {
            return $this->invalid($e);
        }

        return $this->ok(['deleted' => $key]);
    }

    /** The JSON the classic admin exports and imports. */
    #[Route('/class-editor/{kind}/{key}/export', name: 'catlyn_workspace_api_definitions_export', requirements: ['kind' => self::KIND], methods: ['GET'])]
    public function export(string $kind, string $key, Request $request): Response
    {
        $this->editor($request, $kind);
        $def = $this->target($kind, $key);
        $response = new Response(Definitions::exportJson($def), 200, ['Content-Type' => 'application/json']);
        $prefix = $kind === 'objectbricks' ? 'objectbrick' : 'fieldcollection';
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $prefix . '_' . $def->getKey() . '_export.json'));

        return $response;
    }

    /** @return list<array{classname: string, fields: list<string>}> classes with object bricks fields */
    private static function brickTargets(): array
    {
        $out = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $fields = array_values(array_map(static fn (Objectbricks $fd) => $fd->getName(), array_filter($class->getFieldDefinitions(), static fn ($fd) => $fd instanceof Objectbricks)));
            if ($fields) {
                $out[] = ['classname' => (string) $class->getName(), 'fields' => $fields];
            }
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['classname'], $b['classname']));

        return $out;
    }

    private function editor(Request $request, string $kind): void
    {
        $user = $this->account($request);
        if (!$user->isAllowed($kind)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => $kind]));
        }
    }

    private function target(string $kind, string $key): Fieldcollection\Definition|Objectbrick\Definition
    {
        try {
            $def = $this->definitions->get($kind, $key);
        } catch (\Throwable) {
            $def = null;
        }

        return $def ?? throw new NotFoundHttpException('No such definition.');
    }

    private function invalid(ValidationFailed $e): JsonResponse
    {
        return $this->ok(['error' => 'validation', 'message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
