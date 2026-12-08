<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Preference\PreferenceRepository;
use Vezo\CatlynWorkspaceBundle\Security\LoginTarget;

class PreferenceController extends AbstractApiController
{
    #[Route('/preferences', name: 'catlyn_workspace_api_preferences', methods: ['GET'])]
    public function list(Request $request, PreferenceRepository $preferences): JsonResponse
    {
        return $this->ok(['preferences' => (object) $preferences->all($this->account($request)->getId())]);
    }

    #[Route('/preferences/{name}', name: 'catlyn_workspace_api_preference_save', methods: ['PUT'])]
    public function save(string $name, Request $request, PreferenceRepository $preferences, LoginTarget $target): JsonResponse
    {
        $user = $this->account($request);
        if (!in_array($name, PreferenceRepository::NAMES, true)) {
            throw new NotFoundHttpException('Unknown preference.');
        }
        $value = $this->body($request)['value'] ?? null;
        $valid = match ($name) {
            'sidebar' => $value === null || in_array($value, ['expanded', 'collapsed'], true),
            'lastPath' => $value === null || (is_string($value) && strlen($value) <= 500 && $target->isSafe($value)),
            'uiLanguage' => $value === null || (is_string($value) && preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $value)),
            'startPage' => $value === null || in_array($value, ['last', 'dashboard'], true),
        };
        if (!$valid) {
            throw new BadRequestHttpException('Invalid value.');
        }
        $preferences->set($user->getId(), $name, $value);
        if ($name === 'uiLanguage' && $value) {
            // the admin reads the same field, so both UIs speak the same language
            $user->setLanguage($value);
            $user->save();
        }

        return $this->ok(['value' => $value]);
    }
}
