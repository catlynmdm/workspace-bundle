<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Preference\PreferenceRepository;

/** Where to go after signing in: the page asked for, the last page visited, or the dashboard. */
class LoginTarget
{
    public function __construct(private PreferenceRepository $preferences, private string $routePrefix)
    {
    }

    public function resolve(User $user, ?string $requested): string
    {
        // "dashboard" as start page: sign-in lands there unless a link asked for a page
        $last = $this->preferences->get($user->getId(), 'startPage') === 'dashboard' ? null : $this->preferences->get($user->getId(), 'lastPath');
        foreach ([$requested, $last] as $path) {
            if (is_string($path) && $this->isSafe($path)) {
                return $path;
            }
        }

        return $this->routePrefix . '/';
    }

    /** Only paths inside the workspace, so the parameter can't be used to bounce users elsewhere. */
    public function isSafe(string $path): bool
    {
        if (!str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return false;
        }
        $p = parse_url($path, PHP_URL_PATH) ?: '';
        if ($this->routePrefix !== '' && $p !== $this->routePrefix && !str_starts_with($p, $this->routePrefix . '/')) {
            return false;
        }
        $inner = substr($p, strlen($this->routePrefix));

        return !preg_match('#^/(login|logout|api/|admin(/|$))#', $inner);
    }
}
