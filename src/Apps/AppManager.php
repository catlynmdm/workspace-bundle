<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Apps;

use Catlyn\Extension\Bundle\CatlynBundleInterface;
use Catlyn\Extension\Bundle\CatlynBundleManager;
use Catlyn\Model\User;
use Composer\InstalledVersions;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What the marketplace knows about each app: whether its code is there, whether its bundle is
 * registered and installed, and whether an admin switched it off. Other bundles can ask
 * isEnabled() before they add buttons, widgets or jobs.
 */
class AppManager
{
    /** The code is not in vendor/: it needs `composer require`. */
    public const AVAILABLE = 'available';
    /** The code is there, the bundle is not in config/bundles.php. */
    public const DOWNLOADED = 'downloaded';
    /** The bundle is registered, its installer has not run. */
    public const REGISTERED = 'registered';
    public const INSTALLED = 'installed';

    /** @var array<string, bool>|null app id => enabled, only for apps someone switched */
    private ?array $switches = null;

    /** @param array<string, array<string, mixed>> $apps */
    public function __construct(
        #[Autowire('%catlyn_workspace.apps%')]
        private array $apps,
        private KernelInterface $kernel,
        private CatlynBundleManager $bundles,
        private Connection $db,
        #[Autowire('%catlyn_workspace.demo%')]
        private array $demo = [],
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_map(fn (array $app) => $this->describe($app), array_values($this->apps));
    }

    /** @return array<string, mixed>|null */
    public function get(string $id): ?array
    {
        return isset($this->apps[$id]) ? $this->describe($this->apps[$id]) : null;
    }

    /** True unless an admin switched the app off or this demo only shows it. An unknown id counts as enabled. */
    public function isEnabled(string $id): bool
    {
        return !$this->isRestricted($id) && ($this->switches()[$id] ?? true);
    }

    /** Shown in this installation, but not switched on: a public demo names such apps in its configuration. */
    public function isRestricted(string $id): bool
    {
        return in_array($id, $this->demo['restricted_apps'] ?? [], true);
    }

    /** Where "Request a demo" leads; null when the installation names no address. */
    public function contactUrl(): ?string
    {
        return ($this->demo['contact_url'] ?? null) ?: null;
    }

    /** @return list<array{label: string, icon: ?string}> */
    /** In a public demo the workspace follows the browser language and offers no switcher. */
    public function languageLocked(): bool
    {
        return (bool) ($this->demo['lock_language'] ?? false);
    }

    public function isActionRestricted(string $id): bool
    {
        return in_array($id, $this->demo['restricted_actions'] ?? [], true);
    }

    public function demoLoginButtons(): array
    {
        return $this->isRestricted('sso') ? array_values($this->demo['login_buttons'] ?? []) : [];
    }

    /** The app whose bundle a class belongs to, by namespace. */
    public function ownerOf(string $class): ?array
    {
        foreach ($this->apps as $app) {
            if ($app['namespace'] && str_starts_with($class, $app['namespace'])) {
                return $app;
            }
        }

        return null;
    }

    public function setEnabled(string $id, bool $enabled, User $user): void
    {
        $this->db->executeStatement(
            'INSERT INTO `catlyn_workspace_app` (`id`, `enabled`, `modification_date`, `user_modification`) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `enabled` = VALUES(`enabled`), `modification_date` = VALUES(`modification_date`), `user_modification` = VALUES(`user_modification`)',
            [$id, (int) $enabled, time(), $user->getId()]
        );
        $this->switches = null;
    }

    /** Runs the bundle's installer and links its public files. */
    public function install(string $id): void
    {
        $bundle = $this->catlynBundle($id);
        $this->bundles->install($bundle);
        $this->linkAssets($bundle);
    }

    /** Runs the bundle's uninstaller: its tables, settings and permissions go. */
    public function uninstall(string $id): void
    {
        $this->bundles->uninstall($this->catlynBundle($id));
        $this->db->executeStatement('DELETE FROM `catlyn_workspace_app` WHERE `id` = ?', [$id]);
        $this->switches = null;
    }

    private function describe(array $app): array
    {
        $bundle = $this->bundle($app);
        $status = match (true) {
            $bundle === null => $app['bundle'] && class_exists($app['bundle']) ? self::DOWNLOADED : self::AVAILABLE,
            $bundle instanceof CatlynBundleInterface && $this->bundles->getInstaller($bundle) && !$this->bundles->isInstalled($bundle) => self::REGISTERED,
            default => self::INSTALLED,
        };
        $catlyn = $bundle instanceof CatlynBundleInterface;
        $version = null;
        if ($app['package'] && $status !== self::AVAILABLE && InstalledVersions::isInstalled($app['package'])) {
            $version = InstalledVersions::getPrettyVersion($app['package']);
        }
        unset($app['namespace']);

        return $app + [
            'status' => $status,
            'restricted' => $this->isRestricted($app['id']),
            'enabled' => $status === self::INSTALLED && $this->isEnabled($app['id']),
            'version' => $version,
            'canInstall' => $status === self::REGISTERED && $catlyn && $this->bundles->canBeInstalled($bundle),
            'canUninstall' => $status === self::INSTALLED && $catlyn && $this->bundles->canBeUninstalled($bundle),
            'bundleName' => $bundle?->getName() ?? ($app['bundle'] ? substr($app['bundle'], (int) strrpos($app['bundle'], '\\') + 1) : null),
        ];
    }

    private function bundle(array $app): ?BundleInterface
    {
        foreach ($this->kernel->getBundles() as $bundle) {
            if ($app['bundle'] && $bundle instanceof $app['bundle']) {
                return $bundle;
            }
        }

        return null;
    }

    private function catlynBundle(string $id): CatlynBundleInterface
    {
        $bundle = isset($this->apps[$id]) ? $this->bundle($this->apps[$id]) : null;
        if (!$bundle instanceof CatlynBundleInterface) {
            throw new \RuntimeException(sprintf('The bundle of app "%s" is not registered in config/bundles.php.', $id));
        }

        return $bundle;
    }

    /** What `assets:install --symlink --relative` does, for one bundle. A read-only public/ is not an error. */
    private function linkAssets(BundleInterface $bundle): void
    {
        $source = $bundle->getPath() . '/public';
        $target = $this->kernel->getProjectDir() . '/public/bundles/' . preg_replace('/bundle$/', '', strtolower($bundle->getName()));
        if (!is_dir($source) || file_exists($target)) {
            return;
        }
        try {
            $fs = new Filesystem();
            $fs->symlink(rtrim($fs->makePathRelative($source, dirname($target)), '/'), $target);
        } catch (\Throwable) {
            // `bin/console assets:install` does it later
        }
    }

    /** @return array<string, bool> */
    private function switches(): array
    {
        if ($this->switches === null) {
            try {
                $this->switches = array_map('boolval', $this->db->fetchAllKeyValue('SELECT `id`, `enabled` FROM `catlyn_workspace_app`'));
            } catch (\Throwable) {
                // the table comes with a migration; until it ran, nothing is switched off
                return [];
            }
        }

        return $this->switches;
    }
}
