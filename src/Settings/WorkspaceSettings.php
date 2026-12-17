<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Settings;

use Catlyn\Model\Tool\SettingsStore;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Workspace settings an admin may change at runtime. The bundle config (catlyn_workspace.yaml)
 * gives the defaults; changes made in the workspace are stored in the settings store.
 */
class WorkspaceSettings
{
    public const STORE_ID = 'workspace_settings';
    public const STORE_SCOPE = 'catlyn_workspace';

    /** Keys and their shape, in the order the settings page shows them. */
    public const KEYS = [
        'title' => 'string',
        'default_page_size' => 'int',
        'session_timeout' => 'int',
        'reset_token_ttl' => 'int',
        'password_policy' => 'policy',
        'upload_folder' => 'string',
        'max_upload_mb' => 'int',
        'global_search' => 'search',
        'theme' => 'theme',
    ];

    /** @var array<string, mixed>|null */
    private ?array $overrides = null;

    /** @param array<string, mixed> $defaults */
    public function __construct(private array $defaults, private UiTranslator $i18n)
    {
    }

    public function get(string $key): mixed
    {
        $value = $this->overrides()[$key] ?? null;
        $default = $this->defaults[$key] ?? null;
        if ($value === null) {
            return $default;
        }

        return is_array($default) && is_array($value) ? array_replace($default, $value) : $value;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_combine(array_keys(self::KEYS), array_map($this->get(...), array_keys(self::KEYS)));
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return array_intersect_key($this->defaults, self::KEYS);
    }

    /** @return array<string, mixed> only what differs from the bundle config */
    public function overrides(): array
    {
        if ($this->overrides === null) {
            $stored = SettingsStore::get(self::STORE_ID, self::STORE_SCOPE)?->getData();
            $this->overrides = is_string($stored) ? (json_decode($stored, true) ?: []) : [];
        }

        return $this->overrides;
    }

    /**
     * Validates and stores the given values; a value equal to the default drops its override.
     *
     * @param array<string, mixed> $values
     */
    public function save(array $values): void
    {
        $clean = [];
        $errors = [];
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            try {
                $clean[$key] = $this->clean($key, $value);
            } catch (\InvalidArgumentException $e) {
                $errors[$key] = $e->getMessage();
            }
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $next = array_replace($this->overrides(), $clean);
        foreach ($next as $key => $value) {
            if ($value === ($this->defaults[$key] ?? null)) {
                unset($next[$key]);
            }
        }
        $this->write($next);
    }

    /** Back to the bundle config for the given keys, or for all. */
    public function reset(?array $keys = null): void
    {
        $this->write($keys === null ? [] : array_diff_key($this->overrides(), array_flip($keys)));
    }

    /** Forgets what was read, after a rolled-back transaction. */
    public function clearCache(): void
    {
        $this->overrides = null;
    }

    /** Colours as #rrggbb; logos as a path on this site or an http(s) URL, or empty for the built-in one. */
    private function theme(array $value): array
    {
        $out = [];
        foreach (['action', 'accent'] as $key) {
            $colour = strtolower(trim((string) ($value[$key] ?? '')));
            if (!preg_match('/^#[0-9a-f]{6}$/', $colour)) {
                throw new \InvalidArgumentException('Enter colours as #rrggbb.');
            }
            $out[$key] = $colour;
        }
        foreach (['logo', 'logo_inverse', 'logo_mark', 'favicon'] as $key) {
            $url = trim((string) ($value[$key] ?? ''));
            if ($url !== '' && !preg_match('#^(/[^/\s]|https?://)\S*$#', $url)) {
                throw new \InvalidArgumentException('Enter a path starting with / or an http(s) URL.');
            }
            $out[$key] = $url === '' ? null : $url;
        }

        return $out;
    }

    private function write(array $overrides): void
    {
        if ($overrides) {
            SettingsStore::set(self::STORE_ID, json_encode($overrides, JSON_THROW_ON_ERROR), SettingsStore::TYPE_STRING, self::STORE_SCOPE);
        } else {
            SettingsStore::delete(self::STORE_ID, self::STORE_SCOPE);
        }
        $this->overrides = $overrides;
    }

    private function clean(string $key, mixed $value): mixed
    {
        $int = function (mixed $v, int $min, int $max): int {
            if (!is_numeric($v) || (int) $v != $v || $v < $min || $v > $max) {
                throw new \InvalidArgumentException($this->i18n->trans('Enter a whole number from %min% to %max%.', ['%min%' => $min, '%max%' => $max]));
            }

            return (int) $v;
        };

        return match ($key) {
            'title' => trim((string) $value) !== '' && mb_strlen(trim((string) $value)) <= 60
                ? trim((string) $value)
                : throw new \InvalidArgumentException('Enter a title of 1 to 60 characters.'),
            'default_page_size' => $int($value, 10, 500),
            'session_timeout' => $int($value, 0, 1440),
            'reset_token_ttl' => $int($value, 5, 1440),
            'max_upload_mb' => $int($value, 1, 10240),
            'upload_folder' => preg_match('#^/[^<>:"|?*\\\\]*$#', trim((string) $value))
                ? '/' . trim(trim((string) $value), '/')
                : throw new \InvalidArgumentException('Enter a folder path that starts with /.'),
            'password_policy' => is_array($value) ? [
                'min_length' => $int($value['min_length'] ?? 0, 6, 128),
                'uppercase' => (bool) ($value['uppercase'] ?? false),
                'lowercase' => (bool) ($value['lowercase'] ?? false),
                'digit' => (bool) ($value['digit'] ?? false),
                'symbol' => (bool) ($value['symbol'] ?? false),
            ] : throw new \InvalidArgumentException('Invalid password rules.'),
            'global_search' => is_array($value) ? [
                'assets' => (bool) ($value['assets'] ?? false),
                'documents' => (bool) ($value['documents'] ?? false),
                'per_group' => $int($value['per_group'] ?? 0, 1, 20),
            ] : throw new \InvalidArgumentException('Invalid search settings.'),
            'theme' => is_array($value) ? $this->theme($value) : throw new \InvalidArgumentException('Invalid theme.'),
            default => throw new \InvalidArgumentException('Unknown setting.'),
        };
    }
}
