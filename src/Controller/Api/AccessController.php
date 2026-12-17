<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Bundle\AdminBundle\Perspective\Config as Perspectives;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\Document\DocType;
use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\User;
use Catlyn\Tool;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Security\PasswordPolicy;
use Vezo\CatlynWorkspaceBundle\UiLanguages;

/** What the user and role screens need besides users and roles: options, paths, audit log. */
class AccessController extends AbstractAccessController
{
    private const ELEMENT_TABLES = ['object' => ['objects', '`key`'], 'asset' => ['assets', '`filename`'], 'document' => ['documents', '`key`']];

    public function __construct(private Connection $db, private PasswordPolicy $policy)
    {
    }

    #[Route('/access/meta', name: 'catlyn_workspace_api_access_meta', methods: ['GET'])]
    public function meta(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $roles = new User\Role\Listing();
        $roles->setCondition('`type` = ?', ['role']);
        $roles->setOrderKey('name');
        $roles->setOrder('ASC');

        $classes = [];
        $layouts = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $classes[] = ['id' => (string) $class->getId(), 'name' => $class->getName(), 'title' => $class->getTitle() ?: $class->getName()];
        }
        // as in the classic admin: brick layouts are chosen with their class layout, and a
        // class with custom layouts also offers its main layout (id 0)
        $custom = array_filter((new ClassDefinition\CustomLayout\Listing())->load(), static fn ($l) => !str_contains((string) $l->getId(), '.brick.'));
        usort($custom, static fn ($a, $b) => strcmp((string) $a->getName(), (string) $b->getName()));
        $byClass = [];
        foreach ($custom as $layout) {
            $byClass[(string) $layout->getClassId()][] = $layout;
        }
        foreach ($classes as $class) {
            foreach ($byClass[$class['id']] ?? [] as $i => $layout) {
                if ($i === 0) {
                    $layouts[] = ['id' => $class['id'] . '_0', 'classId' => $class['id'], 'name' => $this->i18n->trans('Main layout'), 'main' => true];
                }
                $layouts[] = ['id' => $class['id'] . '_' . $layout->getId(), 'classId' => $class['id'], 'name' => (string) $layout->getName(), 'main' => false];
            }
        }

        return $this->ok([
            'permissions' => $this->catalogue->all($actor->getLanguage()),
            'roles' => array_map(static fn (User\Role $r) => ['id' => (int) $r->getId(), 'name' => (string) $r->getName()], $roles->getRoles()),
            'languages' => Tool::getValidLanguages(),
            'uiLanguages' => UiLanguages::SUPPORTED,
            'classes' => $classes,
            'layouts' => $layouts,
            'docTypes' => array_map(static fn (DocType $t) => ['id' => (string) $t->getId(), 'name' => $t->getName()], (new DocType\Listing())->load()),
            'perspectives' => array_map('strval', array_keys(Perspectives::get())),
            'passwordPolicy' => $this->policy->rules(),
            'actor' => ['id' => (int) $actor->getId(), 'admin' => $actor->isAdmin()],
        ]);
    }

    /** Paths for the workspace picker; only elements the signed-in user can see. */
    #[Route('/access/elements', name: 'catlyn_workspace_api_access_elements', methods: ['GET'])]
    public function elements(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $type = (string) $request->query->get('type', 'object');
        if (!isset(self::ELEMENT_TABLES[$type])) {
            throw new BadRequestHttpException('type must be object, asset or document.');
        }
        [$table, $key] = self::ELEMENT_TABLES[$type];
        $q = trim((string) $request->query->get('q', ''));

        // folders first: rights are usually given on folders
        $rows = $this->db->fetchAllAssociative(
            "SELECT id, IF(id = 1, '/', CONCAT(path, $key)) AS fullPath, type FROM $table
             WHERE CONCAT(path, $key) LIKE ? OR id = 1
             ORDER BY type <> 'folder', LENGTH(path), fullPath LIMIT 60",
            ['%' . addcslashes($q, '%_\\') . '%']
        );

        $out = [];
        foreach ($rows as $row) {
            $element = ElementService::getElementById($type, (int) $row['id']);
            if ($element && ($actor->isAdmin() || $element->isAllowed('list', $actor))) {
                $out[] = ['id' => (int) $row['id'], 'path' => $row['fullPath'], 'type' => $row['type']];
            }
            if (count($out) >= 20) {
                break;
            }
        }

        return $this->ok(['elements' => $out]);
    }

    #[Route('/access/audit', name: 'catlyn_workspace_api_access_audit', methods: ['GET'])]
    public function audit(Request $request): JsonResponse
    {
        $this->manager($request);
        $type = $request->query->get('type');
        $id = $request->query->get('id');

        return $this->ok(['entries' => $this->audit->list(
            in_array($type, ['user', 'role'], true) ? $type : null,
            $id !== null ? (int) $id : null,
            $request->query->getInt('limit', 100)
        )]);
    }
}
