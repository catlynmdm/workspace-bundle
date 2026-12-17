<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller;

use Catlyn\Bundle\AdminBundle\Security\CsrfProtectionHandler;
use Catlyn\Bundle\AdminBundle\Tool as AdminTool;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool;
use Catlyn\Tool\Session;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vezo\CatlynWorkspaceBundle\UiLanguages;
use Vezo\CatlynWorkspaceBundle\Asset\AssetStorage;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;
use Vezo\CatlynWorkspaceBundle\Preference\PreferenceRepository;
use Vezo\CatlynWorkspaceBundle\Apps\AppManager;
use Vezo\CatlynWorkspaceBundle\Security\LoginAuthenticator;
use Vezo\CatlynWorkspaceBundle\Security\LoginTarget;
use Vezo\CatlynWorkspaceBundle\Security\PasswordPolicy;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;
use Vezo\CatlynWorkspaceBundle\Settings\WorkspaceSettings;

/**
 * Serves the single-page app. Every non-API path under the prefix returns the same shell;
 * signed out, only the login pages do.
 */
class WorkspaceController extends AbstractController
{
    private const MANIFEST = '/../../public/build/.vite/manifest.json';
    private const ENTRY = 'src/main.tsx';
    /** The signed-in workspace, imported by the entry once it sees a user. */
    private const APP = 'src/App.tsx';

    public function __construct(
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrfTokens,
        private PasswordPolicy $policy,
        private LoginTarget $target,
        private PreferenceRepository $preferences,
        private AssetStorage $assetStorage,
        private WorkspaceSettings $settings,
        private string $routePrefix,
        private array $frontendExtensions,
        private array $ssoButtons,
        private ?array $demoLogin = null,
        private ?AppManager $apps = null,
        private array $objectActions = [],
        private ?TranslatorInterface $translator = null,
    ) {
    }

    #[Route('/login', name: 'catlyn_workspace_login', methods: ['GET'])]
    #[Route('/login/forgot', name: 'catlyn_workspace_forgot', methods: ['GET'])]
    #[Route('/login/reset/{token}', name: 'catlyn_workspace_reset', requirements: ['token' => '[\w-]+'], methods: ['GET'])]
    public function login(Request $request): Response
    {
        $user = $this->currentUser();
        if ($user) {
            $redirect = $request->query->get('redirect');

            return new RedirectResponse($this->target->resolve($user, is_string($redirect) ? $redirect : null));
        }

        return $this->guest($request);
    }

    #[Route('/login/2fa', name: 'catlyn_workspace_2fa', methods: ['GET'])]
    public function twoFactor(Request $request): Response
    {
        if (!$this->tokens->getToken() instanceof TwoFactorTokenInterface) {
            return $this->redirectToRoute('catlyn_workspace_login');
        }

        return $this->guest($request, twoFactor: true);
    }

    #[Route('/login/2fa-check', name: 'catlyn_workspace_2fa_check', methods: ['POST'])]
    #[Route('/logout', name: 'catlyn_workspace_logout', methods: ['POST'])]
    public function handledByFirewall(): never
    {
        throw new \LogicException('The workspace firewall handles this route.');
    }

    // low priority, so at the root it doesn't shadow other routes
    #[Route('', name: 'catlyn_workspace', methods: ['GET'], priority: -100)]
    #[Route('/{path}', name: 'catlyn_workspace_path', requirements: ['path' => '(?!api/|s/|login(/|$)|admin(/|$)|bundles/|_).*'], methods: ['GET'], priority: -100)]
    public function app(Request $request, CsrfProtectionHandler $csrf): Response
    {
        $user = $this->currentUser();
        if (!$user) {
            return $this->redirectToRoute('catlyn_workspace_login', ['redirect' => $request->getRequestUri()]);
        }
        if (!$user->isAllowed(Permissions::ACCESS)) {
            throw $this->createAccessDeniedException('No access to the workspace.');
        }

        $session = $request->getSession();
        // seed the admin handler's token ourselves; its own generator also touches Twig globals
        Session::useBag($session, static function (AttributeBagInterface $bag): void {
            if (!$bag->get('csrfToken')) {
                $bag->set('csrfToken', bin2hex(random_bytes(20)));
            }
        });
        $permissions = [];
        foreach ([...Permissions::ALL, Permissions::CLASSIC_ADMIN, 'objects', 'assets', 'users', 'classes', 'fieldcollections', 'objectbricks', 'classificationstore', 'selectoptions'] as $key) {
            $permissions[$key] = $user->isAllowed($key);
        }
        $preferences = $this->preferences->all($user->getId());

        // a public demo follows the browser and offers no switcher
        $language = $this->apps?->languageLocked()
            ? ($request->getPreferredLanguage(UiLanguages::SUPPORTED) ?? 'en')
            : ($user->getLanguage() ?: 'en');

        return $this->shell($language, [
            'objectActions' => array_map(fn (array $a) => [
                'id' => $a['id'],
                'target' => $a['target'],
                'label' => $a['label'],
                'icon' => $a['icon'],
                'classes' => $a['classes'],
                'url' => $a['url'],
                'demo' => (bool) $this->apps?->isActionRestricted($a['id']),
            ], array_values(array_filter($this->objectActions, fn (array $a) => $a['url'] !== null || $this->apps?->isActionRestricted($a['id'])))),
            'csrfToken' => $csrf->getCsrfToken($session),
            'logoutToken' => $this->csrfTokens->getToken('catlyn_workspace_logout')->getValue(),
            'adminUrl' => $user->isAdmin() || $user->isAllowed(Permissions::CLASSIC_ADMIN) ? '/admin' : null,
            'preferences' => (object) $preferences,
            'user' => [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'displayName' => trim($user->getFirstname() . ' ' . $user->getLastname()) ?: $user->getName(),
                'email' => $user->getEmail(),
                'language' => $language,
                'admin' => $user->isAdmin(),
                'permissions' => $permissions,
                'twoFactor' => (bool) $user->getTwoFactorAuthentication('enabled'),
            ],
        ]);
    }

    private function guest(Request $request, bool $twoFactor = false): Response
    {
        $language = $request->getPreferredLanguage(UiLanguages::SUPPORTED) ?? 'en';

        return $this->shell($language, [
            'user' => null,
            'loginCsrfToken' => $this->csrfTokens->getToken(LoginAuthenticator::CSRF_ID)->getValue(),
            'twoFactorCsrfToken' => $twoFactor ? $this->csrfTokens->getToken('catlyn_workspace_2fa')->getValue() : null,
            'ssoButtons' => $this->signInButtons(),
            'demoLogin' => $this->demoLogin,
        ]);
    }

    /**
     * The buttons under the password form. While single sign-on is only shown in this demo, they
     * are the configured examples, and selecting one explains how to get it.
     */
    private function signInButtons(): array
    {
        $examples = $this->apps?->demoLoginButtons() ?? [];
        if (!$examples) {
            return $this->ssoButtons;
        }

        return array_map(fn (array $b) => [
            'label' => $b['label'],
            // the login page switches language without a reload, so it gets every one
            'labels' => $this->translator ? array_combine(UiLanguages::SUPPORTED, array_map(
                fn (string $language) => $this->translator->trans($b['label'], [], UiTranslator::DOMAIN, $language),
                UiLanguages::SUPPORTED,
            )) : null,
            'icon' => $b['icon'] ?? null,
            'url' => $this->apps->contactUrl() ?? '',
            'demo' => true,
        ], $examples);
    }

    /**
     * The flag image of each language, the ones the classic admin shows.
     *
     * @return array<string, string>
     */
    private function flags(): array
    {
        $flags = [];
        foreach (array_unique([...Tool::getValidLanguages(), ...UiLanguages::SUPPORTED]) as $language) {
            $flags[$language] = AdminTool::getLanguageFlagFile((string) $language, false);
        }

        return $flags;
    }

    private function shell(string $language, array $bootstrap): Response
    {
        // read per request, so a saved setting shows at once, also on long-running servers
        $title = (string) $this->settings->get('title');
        $theme = (array) $this->settings->get('theme');
        $response = $this->render('@CatlynWorkspace/workspace.html.twig', [
            'title' => $title,
            'language' => $language,
            'assets' => $this->assets(($bootstrap['user'] ?? null) !== null),
            'theme' => $theme,
            'bootstrap' => array_replace([
                'title' => $title,
                'theme' => $theme,
                'basePath' => $this->routePrefix,
                'apiBase' => $this->routePrefix . '/api/v1',
                'language' => $language,
                'uiLanguages' => UiLanguages::SUPPORTED,
                'languageLocked' => (bool) $this->apps?->languageLocked(),
                'locales' => Tool::getValidLanguages(),
                'flags' => $this->flags(),
                'assetStorage' => $this->assetStorage->kind(),
                'defaultPageSize' => (int) $this->settings->get('default_page_size'),
                // a public demo links "Book a demo" in the top bar to this page
                'demoContactUrl' => $this->apps?->contactUrl(),
                'extensions' => array_values($this->frontendExtensions),
                'passwordPolicy' => $this->policy->rules(),
                'csrfToken' => '',
                'adminUrl' => null,
            ], $bootstrap),
        ]);
        // the page carries CSRF tokens and user data
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }

    /** The classic admin's flag for each content and UI language, by language code. */

    /** Fully signed-in user; null while signed out or halfway through two-factor sign-in. */
    private function currentUser(): ?User
    {
        $token = $this->tokens->getToken();
        $user = $token?->getUser();

        return !$token instanceof TwoFactorTokenInterface && $user instanceof SecurityUser ? $user->getUser() : null;
    }

    /**
     * JS/CSS files of the Vite build for the entry point. Chunks it imports are preloaded;
     * signed in, so is the workspace chunk the entry loads at once, with its CSS.
     */
    private function assets(bool $signedIn): array
    {
        $file = __DIR__ . self::MANIFEST;
        if (!is_file($file)) {
            return ['js' => [], 'css' => [], 'preload' => [], 'missing' => true];
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        $entry = $manifest[self::ENTRY] ?? null;
        $base = '/bundles/catlynworkspace/build/';

        $css = $preload = $seen = [];
        $walk = static function (string $key) use (&$walk, $manifest, &$css, &$preload, &$seen): void {
            if (isset($seen[$key]) || !isset($manifest[$key])) {
                return;
            }
            $seen[$key] = true;
            foreach ($manifest[$key]['imports'] ?? [] as $import) {
                $walk($import);
            }
            foreach ($manifest[$key]['css'] ?? [] as $style) {
                $css[$style] = true;
            }
            if ($key !== self::ENTRY) {
                $preload[$manifest[$key]['file']] = true;
            }
        };
        $walk(self::ENTRY);
        if ($signedIn) {
            $walk(self::APP);
        }
        $url = static fn (string $path) => $base . $path;

        return [
            'js' => $entry ? [$base . $entry['file']] : [],
            'css' => array_map($url, array_keys($css)),
            'preload' => array_map($url, array_keys($preload)),
            'missing' => $entry === null,
        ];
    }
}
