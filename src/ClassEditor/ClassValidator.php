<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Helper\ReservedWordsHelper;
use Catlyn\Loader\ImplementationLoader\LoaderInterface;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Doctrine\DBAL\Connection;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Checks a class document before it reaches ClassDefinition::save(), so mistakes come
 * back as field errors (keyed by node path, e.g. layout.0.3.name) instead of exceptions.
 */
final class ClassValidator
{
    public const CLASS_NAME = '/^[A-Za-z][A-Za-z0-9_]{0,62}$/';
    public const CLASS_ID = '/^[A-Za-z0-9_]{1,20}$/';
    public const FIELD_NAME = '/^[A-Za-z][A-Za-z0-9_]{0,62}$/';

    private const CONTEXT_NAMES = ['object' => 'class', 'objectbrick' => 'object brick', 'fieldcollection' => 'field collection', 'classificationstore' => 'classification store key'];

    public function __construct(
        private TypeCatalogue $types,
        #[Autowire(service: 'catlyn.implementation_loader.object.data')] private LoaderInterface $dataTypes,
        private Connection $db,
        #[Autowire(service: 'service_container')] private ContainerInterface $container,
    ) {
    }

    private ?bool $encryption = null;

    /** Whether the database can encrypt tables: MariaDB with a key management plugin loaded. */
    public function encryptionAvailable(): bool
    {
        if ($this->encryption === null) {
            try {
                $this->encryption = (bool) $this->db->fetchOne("SELECT COUNT(*) FROM information_schema.PLUGINS WHERE PLUGIN_TYPE = 'ENCRYPTION' AND PLUGIN_STATUS = 'ACTIVE'");
            } catch (\Throwable) {
                $this->encryption = false;
            }
        }

        return $this->encryption;
    }

    /** @return array<string, string> */
    public function className(string $name, ?string $ownId = null): array
    {
        if (!preg_match(self::CLASS_NAME, $name)) {
            return ['name' => 'Start with a letter; use letters, digits and underscores only (at most 63).'];
        }
        if ((new ReservedWordsHelper())->isReservedWord($name)) {
            return ['name' => sprintf('"%s" is a reserved word.', $name)];
        }
        $other = ClassDefinition::getByName($name);
        if ($other && (string) $other->getId() !== $ownId) {
            return ['name' => 'A class with this name exists.'];
        }

        return [];
    }

    /** @return array<string, string> */
    public function classId(string $id): array
    {
        if (!preg_match(self::CLASS_ID, $id)) {
            return ['id' => 'Use 1 to 20 letters, digits or underscores.'];
        }
        if (ClassDefinition::getById($id, true)) {
            return ['id' => 'A class with this ID exists.'];
        }

        return [];
    }

    /** @return array<string, string> */
    public function document(array $doc, ?string $ownId): array
    {
        $errors = $this->className((string) ($doc['name'] ?? ''), $ownId) + $this->code($doc);
        if (!empty($doc['encryption']) && !$this->encryptionAvailable()) {
            $current = $ownId !== null ? ClassDefinition::getById($ownId) : null;
            if (!$current?->getEncryption()) {
                $errors['encryption'] = 'The database has no encryption key set up.';
            }
        }
        $layout = $doc['layoutDefinitions'] ?? null;
        if (!is_array($layout)) {
            return $errors + ['layout' => 'The layout is missing.'];
        }

        return $errors + $this->layout($layout, 'object');
    }

    /**
     * The PHP names a class may point at must exist, or the generated class files break.
     *
     * @return array<string, string>
     */
    public function code(array $doc): array
    {
        $errors = [];
        $names = static fn (string $key): array => array_values(array_filter(array_map(static fn ($n) => ltrim(trim($n), '\\'), explode(',', (string) ($doc[$key] ?? ''))), static fn (string $n) => $n !== ''));
        $one = function (string $key, string $base, string $what) use ($names, &$errors): void {
            $list = $names($key);
            if (count($list) > 1) {
                $errors[$key] = 'Enter one class name.';
            } elseif ($list && !(class_exists($list[0]) && is_a($list[0], $base, true))) {
                $errors[$key] = sprintf('"%s" is not a class that extends %s.', $list[0], $what);
            }
        };
        $one('parentClass', DataObject\Concrete::class, 'the data object class');
        $one('listingParentClass', DataObject\Listing\Concrete::class, 'the object listing');
        foreach ($names('implementsInterfaces') as $name) {
            if (!interface_exists($name)) {
                $errors['implementsInterfaces'] = sprintf('There is no interface "%s".', $name);
            }
        }
        foreach (['useTraits', 'listingUseTraits'] as $key) {
            foreach ($names($key) as $name) {
                if (!trait_exists($name)) {
                    $errors[$key] = sprintf('There is no trait "%s".', $name);
                }
            }
        }
        foreach (['linkGeneratorReference' => ClassDefinition\LinkGeneratorInterface::class, 'previewGeneratorReference' => ClassDefinition\PreviewGeneratorInterface::class] as $key => $interface) {
            $ref = trim((string) ($doc[$key] ?? ''));
            if ($ref !== '' && !$this->generator($ref, $interface)) {
                $errors[$key] = sprintf('Enter a class or @service that implements %s.', substr(strrchr($interface, '\\') ?: $interface, 1));
            }
        }

        return $errors;
    }

    private function generator(string $ref, string $interface): bool
    {
        if (!str_starts_with($ref, '@')) {
            return class_exists($ref) && is_a($ref, $interface, true);
        }
        try {
            return $this->container->has(substr($ref, 1)) && $this->container->get(substr($ref, 1)) instanceof $interface;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Checks the nodes of a layout tree for a class, object brick or field collection.
     *
     * @return array<string, string>
     */
    public function layout(array $layout, string $context): array
    {
        $errors = [];
        $seen = [];
        ClassDocument::each($layout, function (array $node, string $path, bool $inLocalized) use (&$errors, &$seen, $context): void {
            if ($path === 'layout') {
                return;
            }
            $type = (string) ($node['fieldtype'] ?? '');
            $kind = (string) ($node['datatype'] ?? '');
            $entry = $this->types->get($type);
            if (!$entry || $entry['kind'] !== $kind) {
                $errors[$path . '.fieldtype'] = sprintf('Unknown %s type "%s".', $kind ?: 'node', $type);

                return;
            }
            if ($kind === 'layout') {
                return;
            }
            if (!$this->types->allows($type, $context)) {
                $errors[$path . '.fieldtype'] = sprintf('A %s cannot hold a "%s" field.', self::CONTEXT_NAMES[$context] ?? $context, $type);

                return;
            }

            $name = (string) ($node['name'] ?? '');
            // several localized containers are fine: Catlyn merges them into one
            if ($type === 'localizedfields') {
                if ($inLocalized) {
                    $errors[$path . '.fieldtype'] = 'Localized fields cannot be nested.';
                }

                return;
            }
            if (!preg_match(self::FIELD_NAME, $name)) {
                $errors[$path . '.name'] = 'Start with a letter; use letters, digits and underscores only (at most 63).';

                return;
            }
            $fd = $this->instance($type);
            if ($fd) {
                $fd->setName($name);
                if ($fd->isForbiddenName()) {
                    $errors[$path . '.name'] = sprintf('"%s" is reserved by Catlyn.', $name);

                    return;
                }
            }
            if (isset($seen[strtolower($name)])) {
                $errors[$path . '.name'] = 'Another field already uses this name.';

                return;
            }
            $seen[strtolower($name)] = $path;
            $errors += $this->typeRules($node, $path);
        });
        return $errors;
    }

    /** @return array<string, string> */
    private function typeRules(array $node, string $path): array
    {
        $errors = [];
        $errors += $this->references($node, $path);
        if (is_array($node['options'] ?? null) && empty($node['optionsProviderClass'])) {
            $values = [];
            foreach ($node['options'] as $i => $option) {
                $value = (string) ($option['value'] ?? '');
                if (isset($values[$value])) {
                    $errors[$path . '.options.' . $i] = sprintf('The value "%s" is used twice.', $value);
                }
                $values[$value] = true;
            }
        }
        if (($node['optionsProviderType'] ?? null) === 'select_options'
            && (($node['optionsProviderClass'] ?? null) !== SelectOptionSets::PROVIDER || SelectOptionSets::byEnumName((string) ($node['optionsProviderData'] ?? '')) === null)) {
            $errors[$path . '.optionsProviderData'] = 'Choose select options.';
        }
        if (($node['regex'] ?? '') !== '' && @preg_match('/' . str_replace('/', '\/', (string) $node['regex']) . '/', '') === false) {
            $errors[$path . '.regex'] = 'This is not a valid regular expression.';
        }
        foreach (['minValue', 'maxValue', 'maxItems', 'columnLength', 'decimalSize', 'decimalPrecision', 'width', 'height'] as $key) {
            $value = $node[$key] ?? null;
            if ($value !== null && $value !== '' && !is_numeric($value)) {
                $errors[$path . '.' . $key] = 'Enter a number.';
            }
        }
        if (is_numeric($node['minValue'] ?? null) && is_numeric($node['maxValue'] ?? null) && $node['minValue'] > $node['maxValue']) {
            $errors[$path . '.maxValue'] = 'The maximum is below the minimum.';
        }

        return $errors;
    }

    /**
     * Settings that name other things must name ones that exist.
     *
     * @return array<string, string>
     */
    private function references(array $node, string $path): array
    {
        $errors = [];
        $source = $node['optionsProviderType'] ?? null;
        $provider = trim((string) ($node['optionsProviderClass'] ?? ''));
        if (($source === 'class' || ($source === null && $provider !== '')) && array_key_exists('optionsProviderClass', $node)) {
            $ok = $provider !== '' && ($this->generator($provider, ClassDefinition\DynamicOptionsProvider\SelectOptionsProviderInterface::class)
                || $this->generator($provider, ClassDefinition\DynamicOptionsProvider\MultiSelectOptionsProviderInterface::class));
            if (!$ok) {
                $errors[$path . '.optionsProviderClass'] = 'Enter a class or @service that provides options.';
            }
        }
        if ($source === 'select_options' && !SelectOptionSets::byEnumName((string) ($node['optionsProviderData'] ?? ''))) {
            $errors[$path . '.optionsProviderData'] = 'Choose an option set.';
        }
        if (is_array($node['validUnits'] ?? null)) {
            foreach ($node['validUnits'] as $id) {
                if (!DataObject\QuantityValue\Unit::getById((string) $id)) {
                    $errors[$path . '.validUnits'] = sprintf('There is no unit "%s".', $id);
                }
            }
        }
        $unit = (string) ($node['defaultUnit'] ?? '');
        if ($unit !== '' && (!DataObject\QuantityValue\Unit::getById($unit) || (!empty($node['validUnits']) && !in_array($unit, array_map('strval', $node['validUnits']), true)))) {
            $errors[$path . '.defaultUnit'] = 'Choose one of the allowed units.';
        }
        if (in_array($node['fieldtype'] ?? '', ['fieldcollections', 'objectbricks'], true) && is_array($node['allowedTypes'] ?? null)) {
            foreach ($node['allowedTypes'] as $key) {
                $found = $node['fieldtype'] === 'objectbricks' ? DataObject\Objectbrick\Definition::getByKey((string) $key) : DataObject\Fieldcollection\Definition::getByKey((string) $key);
                if (!$found) {
                    $errors[$path . '.allowedTypes'] = sprintf('There is no definition "%s".', $key);
                }
            }
        }
        if ((string) ($node['allowedClassId'] ?? '') !== '' && !ClassDefinition::getByName((string) $node['allowedClassId'])) {
            $errors[$path . '.allowedClassId'] = sprintf('There is no class "%s".', $node['allowedClassId']);
        }

        return $errors;
    }

    private function instance(string $type): ?Data
    {
        $fd = $this->dataTypes->supports($type) ? $this->dataTypes->build($type) : null;

        return $fd instanceof Data ? $fd : null;
    }
}
