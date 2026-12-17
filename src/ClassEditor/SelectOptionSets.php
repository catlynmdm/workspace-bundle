<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Cache\RuntimeCache;
use Catlyn\Helper\ReservedWordsHelper;
use Catlyn\Bundle\CoreBundle\OptionsProvider\SelectOptionsOptionsProvider;
use Catlyn\Model\DataObject\SelectOptions\Config;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Select options: option lists that select fields share, saved as PHP enums
 * the way the classic admin saves them.
 */
final class SelectOptionSets
{
    /** Catlyn's own rule, anchored: a capital letter, then letters and digits. */
    public const ID = '/^[A-Z][A-Za-z0-9]{0,62}$/';

    /** The options provider a select field names to use a set. */
    public const PROVIDER = SelectOptionsOptionsProvider::class;

    private const CASE_NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /** Catlyn labels each usage with one of these prefixes. */
    private const KINDS = ['Class ' => 'class', 'Field Collection ' => 'fieldcollection', 'Objectbrick ' => 'objectbrick', 'Classification Store ' => 'classificationstore'];

    public function __construct(private UiTranslator $i18n)
    {
    }

    /** @return list<array{id: string, group: string, enumName: string, options: int, usage: list<array{kind: string, class: string, field: string}>, writable: bool}> */
    public function list(): array
    {
        $out = [];
        foreach ((new Config\Listing())->load() as $config) {
            $out[] = [
                'id' => $config->getId(),
                'group' => (string) $config->getGroup(),
                'enumName' => $config->getEnumName(true),
                'options' => count($config->getSelectOptions()),
                'usage' => self::usage($config),
                'writable' => self::writable($config),
            ];
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['id'], $b['id']));

        return $out;
    }

    public function get(string $id): ?Config
    {
        return Config::getById($id);
    }

    public function document(Config $config): array
    {
        return [
            'id' => $config->getId(),
            'group' => (string) $config->getGroup(),
            'enumName' => $config->getEnumName(true),
            'useTraits' => $config->getUseTraits(),
            'implementsInterfaces' => $config->getImplementsInterfaces(),
            'options' => $config->getSelectOptionsAsData(),
            'usage' => self::usage($config),
            'writable' => self::writable($config),
        ];
    }

    public function create(string $id, string $group): Config
    {
        if (!preg_match(self::ID, $id)) {
            throw new ValidationFailed(['id' => 'Start with a capital letter; use letters and digits only.']);
        }
        if ((new ReservedWordsHelper())->isReservedWord($id)) {
            throw new ValidationFailed(['id' => $this->i18n->trans('"%id%" is a reserved word.', ['%id%' => $id])]);
        }
        // the enum file is named after the ID, so IDs differing only in case collide
        if ((new Config\Listing())->hasConfig($id)) {
            throw new ValidationFailed(['id' => 'This ID is taken.']);
        }
        $config = Config::createFromData([Config::PROPERTY_ID => $id, Config::PROPERTY_GROUP => $group ?: null]);
        $config->save();
        RuntimeCache::set('selectoptions_' . $id, null);

        return Config::getById($id) ?? $config;
    }

    public function save(Config $config, array $data): Config
    {
        if (!self::writable($config)) {
            throw new ValidationFailed(['_' => 'These select options are defined in configuration files and cannot be changed here.']);
        }
        $options = [];
        $errors = [];
        $values = [];
        $names = [];
        foreach (array_values(is_array($data['options'] ?? null) ? $data['options'] : []) as $i => $option) {
            $value = trim((string) ($option['value'] ?? ''));
            $label = trim((string) ($option['label'] ?? ''));
            $name = trim((string) ($option['name'] ?? ''));
            if ($value === '') {
                $errors["options.$i.value"] = 'Enter a value.';
            } elseif (isset($values[$value])) {
                $errors["options.$i.value"] = $this->i18n->trans('The value "%value%" is used twice.', ['%value%' => $value]);
            }
            if ($name !== '' && !preg_match(self::CASE_NAME, $name)) {
                $errors["options.$i.name"] = 'Use letters, digits and underscores, not starting with a digit.';
            } elseif ($name !== '' && isset($names[strtolower($name)])) {
                $errors["options.$i.name"] = 'Another option already uses this name.';
            }
            $values[$value] = true;
            if ($name !== '') {
                $names[strtolower($name)] = true;
            }
            $options[] = ['value' => $value, 'label' => $label === '' ? $value : $label, 'name' => $name];
        }
        foreach (['useTraits', 'implementsInterfaces'] as $key) {
            $list = trim((string) ($data[$key] ?? ''));
            if ($list !== '' && !preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*(\s*,\s*\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*)*$/', $list)) {
                $errors[$key] = 'Enter PHP names, separated by commas.';
            }
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $next = Config::createFromData([
            Config::PROPERTY_ID => $config->getId(),
            Config::PROPERTY_GROUP => trim((string) ($data['group'] ?? '')) ?: null,
            Config::PROPERTY_USE_TRAITS => trim((string) ($data['useTraits'] ?? '')),
            Config::PROPERTY_IMPLEMENTS_INTERFACES => trim((string) ($data['implementsInterfaces'] ?? '')),
            Config::PROPERTY_SELECT_OPTIONS => $options,
        ]);
        $next->save();
        // a built config does not know where it is stored, so drop it and load it again
        RuntimeCache::set('selectoptions_' . $next->getId(), null);

        return Config::getById($next->getId()) ?? $next;
    }

    /** Catlyn refuses while a class field still uses the options; that comes back as an error. */
    public function delete(Config $config): void
    {
        $usage = self::usage($config);
        if ($usage) {
            throw new ValidationFailed(['_' => $this->i18n->trans('Still used by %fields%.', ['%fields%' => implode(', ', array_map(static fn (array $u) => $u['class'] . '.' . $u['field'], $usage))])]);
        }
        if (!self::writable($config)) {
            throw new ValidationFailed(['_' => 'These select options are defined in configuration files and cannot be deleted here.']);
        }
        $id = $config->getId();
        $config->delete();
        RuntimeCache::set('selectoptions_' . $id, null);
    }

    /** The set a select field points at, or null when it uses none. */
    public static function byEnumName(string $enumName): ?Config
    {
        foreach ((new Config\Listing())->load() as $config) {
            if (trim($enumName, '\\ ') === $config->getEnumName(true) || $enumName === $config->getEnumName()) {
                return $config;
            }
        }

        return null;
    }

    /** @return list<array{kind: string, class: string, field: string}> */
    private static function usage(Config $config): array
    {
        $out = [];
        foreach ($config->getFieldsUsedIn() as $label => $fields) {
            $kind = 'class';
            $name = (string) $label;
            foreach (self::KINDS as $prefix => $k) {
                if (str_starts_with($name, $prefix)) {
                    [$kind, $name] = [$k, substr($name, strlen($prefix))];
                    break;
                }
            }
            foreach ($fields as $field) {
                $out[] = ['kind' => $kind, 'class' => $name, 'field' => (string) $field];
            }
        }

        return $out;
    }

    private static function writable(Config $config): bool
    {
        return $config->isWriteable();
    }
}
