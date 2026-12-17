<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Catlyn\Tool;
use Catlyn\Tool\Authentication;
use Catlyn\Tool\Storage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Access\AccessState;
use Vezo\CatlynWorkspaceBundle\Access\AuditLog;
use Vezo\CatlynWorkspaceBundle\Access\EffectivePermissions;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Security\PasswordPolicy;
use Vezo\CatlynWorkspaceBundle\Security\ResetMailer;

/** Users: list, create, edit, delete, password and two-factor resets. */
class AccessUserController extends AbstractAccessController
{
    private const PROFILE = ['firstname', 'lastname', 'email', 'language'];
    private const AVATAR_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
    private const AVATAR_MAX = 2 * 1024 * 1024;

    public function __construct(
        private PasswordPolicy $policy,
        private ResetMailer $mailer,
        private EffectivePermissions $effective,
    ) {
    }

    #[Route('/access/users', name: 'catlyn_workspace_api_access_users', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->manager($request);
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        $role = $request->query->getInt('role');
        $status = (string) $request->query->get('status', 'all');
        $kind = (string) $request->query->get('kind', 'all');

        $list = new User\Listing();
        $list->setCondition('`type` = ? AND id > 0', ['user']);
        $list->setOrderKey('name');
        $list->setOrder('ASC');

        $users = [];
        foreach ($list->load() as $user) {
            if ($status === 'active' && !$user->isActive() || $status === 'inactive' && $user->isActive()) {
                continue;
            }
            if ($kind === 'admin' && !$user->isAdmin() || $kind === 'user' && $user->isAdmin()) {
                continue;
            }
            if ($role && !in_array($role, array_map('intval', $user->getRoles()), true)) {
                continue;
            }
            $haystack = mb_strtolower(implode(' ', [$user->getName(), $user->getFirstname(), $user->getLastname(), $user->getEmail()]));
            if ($q !== '' && !str_contains($haystack, $q)) {
                continue;
            }
            $users[] = $this->summary($user);
        }

        return $this->ok(['users' => $users]);
    }

    #[Route('/access/users', name: 'catlyn_workspace_api_access_user_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $this->body($request);
        $name = trim((string) ($data['username'] ?? ''));

        $errors = [];
        if (!preg_match('/^[A-Za-z0-9._@-]{2,50}$/', $name)) {
            $errors['username'] = 'Use 2 to 50 letters, digits, dots, dashes, underscores or @.';
        } elseif ($this->nameTaken($name)) {
            $errors['username'] = 'This username is taken.';
        }
        if ($errors) {
            return $this->invalid(new ValidationFailed($errors));
        }

        $user = User::create(['parentId' => 0, 'name' => $name, 'password' => null, 'active' => true]);
        try {
            $response = $this->apply($user, $data + ['active' => true], $actor, 'create');
        } catch (\Throwable $e) {
            // nothing half-made stays behind
            $user->delete();
            if ($e instanceof ValidationFailed) {
                return $this->invalid($e);
            }

            throw $e;
        }
        if (!empty($data['invite']) && $user->getEmail()) {
            $response['invited'] = $this->mailer->send($user, $request->getScheme());
        }

        return $this->ok($response, Response::HTTP_CREATED);
    }

    #[Route('/access/users/{id}', name: 'catlyn_workspace_api_access_user', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function get(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);

        return $this->ok(['user' => $this->detail($user)]);
    }

    #[Route('/access/users/{id}', name: 'catlyn_workspace_api_access_user_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);

        try {
            return $this->ok($this->apply($user, $this->body($request), $actor, 'update'));
        } catch (\Throwable $e) {
            $this->forget($user);
            if ($e instanceof ValidationFailed) {
                return $this->invalid($e);
            }

            throw $e;
        }
    }

    #[Route('/access/users/{id}', name: 'catlyn_workspace_api_access_user_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);
        $this->rules->checkDelete($actor, $user);

        $this->audit->record($actor, 'delete', $user, ['state' => [AccessState::read($user), null]]);
        $user->delete();

        return $this->ok(['ok' => true]);
    }

    /** mode "email" sends a reset link; "temporary" sets a random password and returns it once. */
    #[Route('/access/users/{id}/reset-password', name: 'catlyn_workspace_api_access_user_reset_password', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resetPassword(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);
        $mode = (string) ($this->body($request)['mode'] ?? 'email');

        if ($mode === 'temporary') {
            $password = $this->temporaryPassword();
            $user->setPassword(Authentication::getPasswordHash($user->getName(), $password));
            $user->save();
            $this->audit->record($actor, 'reset_password', $user, ['mode' => 'temporary']);

            return $this->ok(['password' => $password]);
        }

        if (!$user->getEmail()) {
            return $this->invalid(new ValidationFailed(['email' => 'The user has no email address.']));
        }
        $sent = $this->mailer->send($user, $request->getScheme());
        $this->audit->record($actor, 'reset_password', $user, ['mode' => 'email', 'sent' => $sent]);

        return $this->ok(['sent' => $sent]);
    }

    #[Route('/access/users/{id}/reset-2fa', name: 'catlyn_workspace_api_access_user_reset_2fa', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resetTwoFactor(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);
        // same as the classic admin: the user sets it up again at the next sign-in
        $user->setTwoFactorAuthentication('enabled', false);
        $user->setTwoFactorAuthentication('secret', '');
        $user->save();
        $this->audit->record($actor, 'reset_2fa', $user);

        return $this->ok(['user' => $this->detail($user)]);
    }

    #[Route('/access/users/{id}/avatar', name: 'catlyn_workspace_api_access_user_avatar', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function avatar(int $id, Request $request): Response
    {
        $actor = $this->account($request);
        if ($actor->getId() !== $id) {
            $this->rules->requireManager($actor);
        }
        $user = User::getById($id);
        if (!$user instanceof User || !$this->hasAvatar($user)) {
            throw new NotFoundHttpException('No picture.');
        }
        $stream = $user->getImage(96, 96);

        return new StreamedResponse(static function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    #[Route('/access/users/{id}/avatar', name: 'catlyn_workspace_api_access_user_avatar_upload', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function uploadAvatar(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);
        $file = $request->files->get('file');
        if (!$file || !$file->isValid()) {
            return $this->invalid(new ValidationFailed(['avatar' => 'Choose a picture to upload.']));
        }
        if (!in_array($file->getMimeType(), self::AVATAR_TYPES, true)) {
            return $this->invalid(new ValidationFailed(['avatar' => 'Use a PNG, JPEG, GIF or WebP picture.']));
        }
        if ($file->getSize() > self::AVATAR_MAX) {
            return $this->invalid(new ValidationFailed(['avatar' => 'The picture is larger than 2 MB.']));
        }
        $user->setImage($file->getPathname());
        $this->audit->record($actor, 'avatar', $user, ['avatar' => [null, 'uploaded']]);

        return $this->ok(['user' => $this->detail($user)]);
    }

    #[Route('/access/users/{id}/avatar', name: 'catlyn_workspace_api_access_user_avatar_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteAvatar(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $user = $this->target($id, $actor);
        if ($this->hasAvatar($user)) {
            $user->setImage(null);
            $this->audit->record($actor, 'avatar', $user, ['avatar' => ['uploaded', null]]);
        }

        return $this->ok(['user' => $this->detail($user)]);
    }

    #[Route('/access/users/{id}/effective', name: 'catlyn_workspace_api_access_user_effective', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function effective(int $id, Request $request): JsonResponse
    {
        $actor = $this->manager($request);

        return $this->ok($this->effective->for($this->target($id, $actor)));
    }

    /** @throws ValidationFailed */
    private function apply(User $user, array $data, User $actor, string $action): array
    {
        $before = $this->auditable($user);
        $errors = [];
        foreach (self::PROFILE as $field) {
            if (array_key_exists($field, $data)) {
                $user->{'set' . ucfirst($field)}(trim((string) $data[$field]) ?: ($field === 'language' ? 'en' : null));
            }
        }
        if (($email = $user->getEmail()) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'This is not a valid email address.';
        }
        if (array_key_exists('contentLanguages', $data)) {
            $languages = array_values(array_unique(array_map('strval', (array) $data['contentLanguages'])));
            if ($unknown = array_diff($languages, Tool::getValidLanguages())) {
                $errors['contentLanguages'] = $this->i18n->trans('Unknown language: %names%', ['%names%' => implode(', ', $unknown)]);
            } else {
                $user->setContentLanguages($languages);
            }
        }
        if (array_key_exists('admin', $data)) {
            $user->setAdmin((bool) $data['admin']);
        }
        if (array_key_exists('active', $data)) {
            $user->setActive((bool) $data['active']);
        }
        if (array_key_exists('twoFactorRequired', $data)) {
            $user->setTwoFactorAuthentication('required', (bool) $data['twoFactorRequired']);
        }
        if (($password = (string) ($data['password'] ?? '')) !== '') {
            if ($violations = $this->policy->violations($password, $user->getName())) {
                $errors['password'] = implode(' ', $violations);
            } else {
                $user->setPassword(Authentication::getPasswordHash($user->getName(), $password));
            }
        }
        $after = [];
        try {
            $after = AccessState::write($user, $data, $this->known(), $this->i18n);
        } catch (ValidationFailed $e) {
            $errors += $e->errors;
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $after = $this->auditable($user) + $after;
        $this->rules->checkGrant($actor, $user, $before, $after);
        $user->save();
        $this->remember($user);

        $changes = AuditLog::diff($before, $this->auditable($user));
        if (isset($data['password']) && $data['password'] !== '') {
            $changes['password'] = ['***', '***'];
        }
        if ($changes || $action === 'create') {
            $this->audit->record($actor, $action, $user, $changes);
        }

        return ['user' => $this->detail($user)];
    }

    private function auditable(User $user): array
    {
        return AccessState::read($user) + [
            'firstname' => $user->getFirstname(),
            'lastname' => $user->getLastname(),
            'email' => $user->getEmail(),
            'language' => $user->getLanguage(),
            'contentLanguages' => $user->getContentLanguages(),
            'twoFactorRequired' => (bool) $user->getTwoFactorAuthentication('required'),
        ];
    }

    private function hasAvatar(User $user): bool
    {
        return Storage::get('admin')->fileExists(sprintf('/user-image/user-%d.png', $user->getId()));
    }

    private function target(int $id, User $actor): User
    {
        $user = User::getById($id);
        if (!$user instanceof User) {
            throw new NotFoundHttpException('User not found.');
        }
        $this->rules->checkTarget($actor, $user);

        return $user;
    }

    private function summary(User $user): array
    {
        $last = $user->getLastLogin();

        return [
            'id' => (int) $user->getId(),
            'username' => (string) $user->getName(),
            'name' => trim($user->getFirstname() . ' ' . $user->getLastname()),
            'email' => (string) $user->getEmail(),
            'admin' => $user->isAdmin(),
            'active' => $user->isActive(),
            'roles' => array_map('intval', $user->getRoles()),
            'lastLogin' => $last ? date(DATE_ATOM, $last) : null,
            'avatar' => $this->hasAvatar($user),
            'twoFactor' => (bool) ($user->getTwoFactorAuthentication('enabled') || $user->getTwoFactorAuthentication('secret')),
        ];
    }

    private function detail(User $user): array
    {
        return $this->summary($user) + [
            'firstname' => (string) $user->getFirstname(),
            'lastname' => (string) $user->getLastname(),
            'language' => $user->getLanguage(),
            'contentLanguages' => $user->getContentLanguages(),
            'twoFactorRequired' => (bool) $user->getTwoFactorAuthentication('required'),
            'state' => AccessState::read($user),
        ];
    }

    private function temporaryPassword(): string
    {
        // satisfies the usual rules: upper, lower, digit, symbol
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!#%+-?@'];
        $chars = array_map(static fn (string $s) => $s[random_int(0, strlen($s) - 1)], $sets);
        $all = implode('', $sets);
        while (count($chars) < 16) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }
}
