<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Bundle\AdminBundle\Security\CsrfProtectionHandler;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Service\Attribute\Required;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

abstract class AbstractApiController extends AbstractController
{
    protected SchemaProvider $schemas;

    /** Messages with variable parts; plain ones are translated in ok(). */
    protected UiTranslator $i18n;

    private CsrfProtectionHandler $csrf;

    #[Required]
    public function setDependencies(SchemaProvider $schemas, CsrfProtectionHandler $csrf, UiTranslator $i18n): void
    {
        $this->schemas = $schemas;
        $this->csrf = $csrf;
        $this->i18n = $i18n;
    }

    /** Current Catlyn user; also checks workspace and object access, and CSRF for writes. */
    protected function guard(Request $request, ?string $permission = null): User
    {
        $user = $this->account($request);
        foreach (array_filter(['objects', $permission]) as $key) {
            if (!$user->isAllowed($key)) {
                throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => $key]));
            }
        }

        // the workspace is an editing tool: show unpublished objects like the admin does
        DataObject::setHideUnpublished(false);

        return $user;
    }

    /** Signed-in user with workspace access, for calls that are about the user, not the data. */
    protected function account(Request $request): User
    {
        // not logged in: Symfony hands over to the entry point (401 for the API)
        $this->denyAccessUnlessGranted('ROLE_CATLYN_USER');
        $securityUser = $this->getUser();
        if (!$securityUser instanceof SecurityUser) {
            throw new AccessDeniedHttpException('Not logged in.');
        }
        $user = $securityUser->getUser();
        if (!$user->isAllowed(Permissions::ACCESS)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => Permissions::ACCESS]));
        }
        if (!$request->isMethodSafe()) {
            $this->csrf->checkCsrfToken($request);
        }

        return $user;
    }

    /** Object the user may at least view. */
    protected function load(int $id, User $user): Concrete
    {
        $object = DataObject\Concrete::getById($id);
        if (!$object instanceof Concrete) {
            throw new NotFoundHttpException('Object not found.');
        }
        if (!$object->isAllowed('view', $user)) {
            throw new AccessDeniedHttpException('You cannot view this object.');
        }

        return $object;
    }

    protected function schemaFor(string $class): array
    {
        $schema = $this->schemas->getByName($class);
        if (!$schema) {
            throw new NotFoundHttpException($this->i18n->trans('Unknown class "%class%".', ['%class%' => $class]));
        }

        return $schema;
    }

    protected function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            throw new BadRequestHttpException('Expected a JSON object.');
        }

        return $data;
    }

    protected function ok(mixed $data, int $status = 200): JsonResponse
    {
        // user-facing messages in the interface language
        $response = new JsonResponse($this->i18n->translatePayload($data), $status);
        $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $response;
    }
}
