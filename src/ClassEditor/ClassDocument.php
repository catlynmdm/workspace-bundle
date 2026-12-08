<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Service;

/**
 * A class as the editor sees it: the classic export JSON plus id and name.
 * The same shape goes back on save, so import, export and editing share one format.
 */
final class ClassDocument
{
    /** General settings the editor may change; the same list the classic import uses, plus title. */
    public const SETTINGS = [
        'title', 'description', 'icon', 'group', 'allowInherit', 'allowVariants', 'showVariants', 'parentClass',
        'implementsInterfaces', 'listingParentClass', 'useTraits', 'listingUseTraits', 'propertyVisibility',
        'linkGeneratorReference', 'previewGeneratorReference', 'compositeIndices', 'showFieldLookup',
        'enableGridLocking', 'showAppLoggerTab', 'encryption', 'encryptedTables',
    ];

    public static function export(ClassDefinition $class): array
    {
        $data = json_decode(Service::generateClassDefinitionJson($class), true, 512, JSON_THROW_ON_ERROR);

        return ['id' => (string) $class->getId(), 'name' => (string) $class->getName()] + $data + [
            'modificationDate' => (int) $class->getModificationDate(),
        ];
    }

    /** The parts of a document that make up the saved class, for comparing two versions. */
    public static function settings(array $doc): array
    {
        $out = ['name' => (string) ($doc['name'] ?? '')];
        foreach (self::SETTINGS as $key) {
            if (array_key_exists($key, $doc)) {
                $out[$key] = $doc[$key];
            }
        }

        return $out;
    }

    /**
     * Data fields of a layout tree, by name.
     *
     * @return array<string, array{type: string, path: string, parent: string, localized: bool, props: array}>
     */
    public static function fields(?array $root): array
    {
        $out = [];
        if ($root) {
            self::walk($root, 'layout', '', false, $out);
        }

        return $out;
    }

    /** Calls $visit for every node, with its path (layout.0.2) and whether it sits inside localized fields. */
    public static function each(?array $root, callable $visit): void
    {
        if ($root) {
            self::visit($root, 'layout', false, $visit);
        }
    }

    private static function visit(array $node, string $path, bool $localized, callable $visit): void
    {
        $visit($node, $path, $localized);
        $localized = $localized || ($node['fieldtype'] ?? null) === 'localizedfields';
        foreach (array_values($node['children'] ?? $node['childs'] ?? []) as $i => $child) {
            if (is_array($child)) {
                self::visit($child, $path . '.' . $i, $localized, $visit);
            }
        }
    }

    private static function walk(array $node, string $path, string $parent, bool $localized, array &$out): void
    {
        $type = (string) ($node['fieldtype'] ?? '');
        if (($node['datatype'] ?? null) === 'data' && $type !== 'localizedfields') {
            $props = $node;
            unset($props['children'], $props['childs']);
            $out[(string) ($node['name'] ?? '')] = ['type' => $type, 'path' => $path, 'parent' => $parent, 'localized' => $localized, 'props' => $props];
        }
        $here = ($node['datatype'] ?? null) === 'layout' || $type === 'localizedfields' ? (string) ($node['name'] ?? $path) : $parent;
        $localized = $localized || $type === 'localizedfields';
        // fields inside a block live in the block's own data, not in the class table
        if ($type === 'block') {
            return;
        }
        foreach (array_values($node['children'] ?? $node['childs'] ?? []) as $i => $child) {
            if (is_array($child)) {
                self::walk($child, $path . '.' . $i, $here, $localized, $out);
            }
        }
    }
}
