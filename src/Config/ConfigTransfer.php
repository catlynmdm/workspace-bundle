<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Config;

use Catlyn\Model\DataObject\ClassDefinition;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessInput;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;
use Vezo\CatlynWorkspaceBundle\Settings\WorkspaceSettings;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * The workspace configuration as one YAML file: runtime settings, channels, and per class
 * the grid, filter and detail configuration and the completeness rules. Classes are named,
 * not numbered, so a file moves between installations.
 *
 * An import runs in one transaction: a preview applies it, reads the result and rolls back.
 */
final class ConfigTransfer
{
    public const ROOT = 'catlyn_workspace';

    /** Files from catlyn:workspace:config:export before the full export. */
    public const LEGACY_ROOT = 'catlyn_workspace_classes';

    public const SETTINGS = 'settings';
    public const CLASSES = 'classes';

    /** Above this many objects, changed rules leave the scores to the completeness command. */
    public const INLINE_REBUILD_LIMIT = 3000;

    private const MAX_BYTES = 2_000_000;

    public function __construct(
        private Connection $db,
        private SchemaProvider $schemas,
        private ClassConfigRepository $classConfigs,
        private ClassConfigProvider $classConfigProvider,
        private ChannelRepository $channels,
        private RuleRepository $rules,
        private CompletenessStore $store,
        private WorkspaceSettings $settings,
        private UiTranslator $i18n,
    ) {
    }

    /**
     * @param list<string> $parts self::SETTINGS and/or self::CLASSES (channels, class config, rules)
     */
    public function export(array $parts = [self::SETTINGS, self::CLASSES]): array
    {
        $out = ['version' => 1];
        if (in_array(self::SETTINGS, $parts, true)) {
            $out['settings'] = $this->settings->overrides();
        }
        if (in_array(self::CLASSES, $parts, true)) {
            $out['channels'] = array_map(static fn (array $c) => ['code' => $c['code'], 'name' => $c['name'], 'icon' => $c['icon'], 'locales' => $c['locales']], $this->channels->all());
            $out['classes'] = $this->byClassName($this->classConfigs->findAll());
            $out['completeness'] = $this->byClassName($this->rules->all());
        }

        return [self::ROOT => $out];
    }

    public function exportYaml(array $parts = [self::SETTINGS, self::CLASSES]): string
    {
        return Yaml::dump($this->export($parts), 10, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /**
     * @throws ValidationFailed for a file that cannot be read
     */
    public function parse(string $yaml): array
    {
        if (strlen($yaml) > self::MAX_BYTES) {
            throw new ValidationFailed(['file' => 'The file is larger than 2 MB.']);
        }
        try {
            $doc = Yaml::parse($yaml);
        } catch (ParseException $e) {
            throw new ValidationFailed(['file' => $this->i18n->trans('This is not valid YAML: %error%', ['%error%' => $e->getMessage()])]);
        }
        if (is_array($doc) && is_array($doc[self::LEGACY_ROOT] ?? null)) {
            return ['classes' => $doc[self::LEGACY_ROOT]];
        }
        if (!is_array($doc) || !is_array($doc[self::ROOT] ?? null)) {
            throw new ValidationFailed(['file' => $this->i18n->trans('The file has no "%key%" key. Use a file exported here.', ['%key%' => self::ROOT])]);
        }

        return $doc[self::ROOT];
    }

    /**
     * Applies a parsed file. Settings and channels in the file replace the current ones; classes
     * are set one by one, and classes the file does not name keep their configuration. Nothing
     * is written when any part is invalid.
     *
     * @param list<string> $parts what the user may change, as for export()
     *
     * @return array{changes: list<array{section: string, name: string, action: string}>, skipped: list<string>, rebuilt: int, pending: int}
     *
     * @throws ValidationFailed
     */
    public function apply(array $doc, ?int $userId, bool $dryRun, array $parts = [self::SETTINGS, self::CLASSES]): array
    {
        $errors = [];
        foreach (['settings' => self::SETTINGS, 'channels' => self::CLASSES, 'classes' => self::CLASSES, 'completeness' => self::CLASSES] as $key => $part) {
            if (array_key_exists($key, $doc) && !in_array($part, $parts, true)) {
                $errors[$key] = 'You may not change this part of the configuration.';
            } elseif (array_key_exists($key, $doc) && !is_array($doc[$key])) {
                $errors[$key] = 'Expected a list or a map here.';
            }
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $before = $this->snapshot();
        $skipped = [];
        $this->db->beginTransaction();
        try {
            $this->write($doc, $userId, $skipped);
            $after = $this->snapshot();
            if ($dryRun) {
                $this->rollBack();
            } else {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->rollBack();
            }
            throw $e;
        }

        $changes = $this->diff($before, $after);
        [$rebuilt, $pending] = $dryRun ? [0, 0] : $this->rescore($changes);

        return ['changes' => $changes, 'skipped' => $skipped, 'rebuilt' => $rebuilt, 'pending' => $pending];
    }

    private function rollBack(): void
    {
        $this->db->rollBack();
        $this->settings->clearCache();
        $this->channels->clearCache();
        $this->rules->clearCache();
    }

    /** @param list<string> $skipped */
    private function write(array $doc, ?int $userId, array &$skipped): void
    {
        $errors = [];

        if (isset($doc['settings'])) {
            try {
                $this->settings->reset();
                $this->settings->save($doc['settings']);
            } catch (ValidationFailed $e) {
                foreach ($e->errors as $key => $message) {
                    $errors['settings.' . $key] = $message;
                }
            }
        }

        if (isset($doc['channels'])) {
            try {
                $this->channels->replace(CompletenessInput::channels($doc['channels'], $this->i18n));
            } catch (InvalidArgumentException $e) {
                $errors['channels'] = $e->getMessage();
            }
        }
        $codes = array_column($this->channels->all(), 'code');

        foreach ((array) ($doc['classes'] ?? []) as $name => $config) {
            $schema = $this->schemas->getByName((string) $name);
            if (!$schema) {
                $skipped[] = (string) $name;
                continue;
            }
            if (!is_array($config)) {
                $errors['classes.' . $name] = 'Expected the class configuration as a map.';
                continue;
            }
            $this->classConfigProvider->save($schema, $config, $userId);
        }

        foreach ((array) ($doc['completeness'] ?? []) as $name => $rules) {
            $schema = $this->schemas->getByName((string) $name);
            if (!$schema) {
                $skipped[] = (string) $name;
                continue;
            }
            try {
                $this->rules->replace($schema['class']['id'], CompletenessInput::rules($schema, is_array($rules) ? $rules : [], $codes, $this->i18n));
            } catch (InvalidArgumentException $e) {
                $errors['completeness.' . $name] = $e->getMessage();
            }
        }

        if ($errors) {
            throw new ValidationFailed($errors);
        }
        $skipped = array_values(array_unique($skipped));
    }

    /** What an import can change, in a form to compare. */
    private function snapshot(): array
    {
        $doc = $this->export()[self::ROOT];
        $out = [];
        foreach ($doc['settings'] as $key => $value) {
            $out['settings'][$key] = $value;
        }
        foreach ($doc['channels'] as $c) {
            $out['channels'][$c['code']] = $c;
        }
        // stored configuration may predate the normalizer, so compare what the class shows
        foreach (array_keys($doc['classes']) as $name) {
            $schema = $this->schemas->getByName((string) $name);
            $out['classes'][$name] = $schema ? $this->classConfigProvider->get($schema) : $doc['classes'][$name];
        }
        foreach ($doc['completeness'] as $name => $value) {
            $out['completeness'][$name] = $value;
        }

        return $out;
    }

    /** @return list<array{section: string, name: string, action: string}> */
    private function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (['settings', 'channels', 'classes', 'completeness'] as $section) {
            $old = $before[$section] ?? [];
            $new = $after[$section] ?? [];
            foreach (array_keys($old + $new) as $name) {
                $action = match (true) {
                    !array_key_exists($name, $old) => 'added',
                    !array_key_exists($name, $new) => 'removed',
                    $old[$name] != $new[$name] => 'changed',
                    default => null,
                };
                if ($action) {
                    $changes[] = ['section' => $section, 'name' => (string) $name, 'action' => $action];
                }
            }
        }

        return $changes;
    }

    /**
     * Rescores classes whose rules or channels changed, as saving rules in the editor does.
     *
     * @return array{int, int} rescored objects and objects left for the console command
     */
    private function rescore(array $changes): array
    {
        $sections = array_column($changes, 'section');
        $names = in_array('channels', $sections, true)
            ? array_keys($this->byClassName($this->rules->all()))
            : array_column(array_filter($changes, static fn ($c) => $c['section'] === 'completeness'), 'name');
        $rebuilt = $pending = 0;
        foreach (array_unique($names) as $name) {
            $class = ClassDefinition::getByName($name);
            if (!$class) {
                continue;
            }
            $count = $this->store->count($class);
            if ($count <= self::INLINE_REBUILD_LIMIT) {
                $rebuilt += $this->store->rebuild($class);
            } else {
                $pending += $count;
            }
        }

        return [$rebuilt, $pending];
    }

    /** @param array<string, mixed> $byId */
    private function byClassName(array $byId): array
    {
        $out = [];
        foreach ($byId as $id => $value) {
            $class = ClassDefinition::getById((string) $id);
            if ($class) {
                $out[$class->getName()] = $value;
            }
        }
        ksort($out);

        return $out;
    }
}
