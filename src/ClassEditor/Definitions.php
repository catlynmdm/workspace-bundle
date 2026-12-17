<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Cache\RuntimeCache;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data\Fieldcollections;
use Catlyn\Model\DataObject\ClassDefinition\Data\Objectbricks;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Model\DataObject\ClassDefinition\Service;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Field collections and object bricks: fields in a layout tree like a class, saved the
 * way the classic admin saves them. Bricks also name the class fields they may fill.
 */
final class Definitions
{
    public const KINDS = ['fieldcollections' => 'fieldcollection', 'objectbricks' => 'objectbrick'];

    public const KEY = '/^[A-Za-z][A-Za-z0-9_]{0,62}$/';

    public function __construct(private ClassValidator $validator, private UiTranslator $i18n)
    {
    }

    /** @return list<array{key: string, title: string, group: string, fields: int, writable: bool, usage: list<array{class: string, field: string}>}> */
    public function list(string $kind): array
    {
        $out = [];
        foreach ($this->all($kind) as $def) {
            $out[] = [
                'key' => (string) $def->getKey(),
                'title' => (string) $def->getTitle(),
                'group' => (string) $def->getGroup(),
                'fields' => count(ClassDocument::fields(self::tree($def))),
                'writable' => $def->isWritable(),
                'usage' => $this->usage($def),
            ];
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['key'], $b['key']));

        return $out;
    }

    public function get(string $kind, string $key): Fieldcollection\Definition|Objectbrick\Definition|null
    {
        return $kind === 'objectbricks' ? Objectbrick\Definition::getByKey($key) : Fieldcollection\Definition::getByKey($key);
    }

    /** The definition as the editor sees it; the same shape goes back on save. */
    public function document(Fieldcollection\Definition|Objectbrick\Definition $def): array
    {
        $doc = [
            'key' => (string) $def->getKey(),
            'title' => (string) $def->getTitle(),
            'group' => (string) $def->getGroup(),
            'parentClass' => (string) $def->getParentClass(),
            'implementsInterfaces' => (string) $def->getImplementsInterfaces(),
            'layoutDefinitions' => self::root(self::tree($def) ?? []),
        ];
        if ($def instanceof Objectbrick\Definition) {
            // entries of classes that were deleted since are left out; saving drops them
            $doc['classDefinitions'] = [];
            foreach ($def->getClassDefinitions() as $cd) {
                $class = self::classOf((string) $cd['classname']);
                if ($class) {
                    $doc['classDefinitions'][] = ['classname' => (string) $class->getName(), 'fieldname' => (string) $cd['fieldname']];
                }
            }
        }

        return ['document' => $doc, 'writable' => $def->isWritable(), 'usage' => $this->usage($def)];
    }

    public function create(string $kind, string $key, string $title, string $group): Fieldcollection\Definition|Objectbrick\Definition
    {
        $errors = $this->keyErrors($kind, $key);
        if ($errors) {
            throw new ValidationFailed($errors);
        }
        $def = $kind === 'objectbricks' ? new Objectbrick\Definition() : new Fieldcollection\Definition();
        $def->setKey($key);
        $def->setTitle($title);
        $def->setGroup($group);
        $def->setLayoutDefinitions(self::layout(self::root([])));
        $def->save();

        return $def;
    }

    /**
     * Saves a document. Fields that disappear take their stored values with them,
     * so their names must be in $confirmed.
     *
     * @param list<string> $confirmed
     *
     * @return list<string> the removed fields
     */
    public function save(Fieldcollection\Definition|Objectbrick\Definition $def, array $doc, array $confirmed): array
    {
        if (!$def->isWritable()) {
            throw new ValidationFailed(['_' => 'This definition is defined in configuration files and cannot be changed here.']);
        }
        $kind = $def instanceof Objectbrick\Definition ? 'objectbricks' : 'fieldcollections';
        $layout = self::root(is_array($doc['layoutDefinitions'] ?? null) ? $doc['layoutDefinitions'] : []);
        $errors = $this->validator->layout($layout, self::KINDS[$kind]);
        if (($doc['parentClass'] ?? '') !== '' && !preg_match('/^[A-Za-z_\\\\][A-Za-z0-9_\\\\]*$/', (string) $doc['parentClass'])) {
            $errors['parentClass'] = 'Enter a PHP class name.';
        }
        $classes = [];
        if ($def instanceof Objectbrick\Definition) {
            [$classes, $classErrors] = $this->allowedIn($doc['classDefinitions'] ?? []);
            $errors += $classErrors;
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $removed = array_values(array_diff(array_keys(ClassDocument::fields(self::tree($def))), array_keys(ClassDocument::fields($layout))));
        $missing = array_values(array_diff($removed, $confirmed));
        if ($missing) {
            throw new ValidationFailed(['_' => $this->i18n->trans('Confirm that the stored values of these fields will be lost: %fields%.', ['%fields%' => implode(', ', $missing)])]);
        }

        $def->setTitle(trim((string) ($doc['title'] ?? '')));
        $def->setGroup(trim((string) ($doc['group'] ?? '')));
        $def->setParentClass(trim((string) ($doc['parentClass'] ?? '')));
        $def->setImplementsInterfaces(trim((string) ($doc['implementsInterfaces'] ?? '')));
        $def->setLayoutDefinitions(self::layout($layout));
        if ($def instanceof Objectbrick\Definition) {
            // entries marked deleted make Catlyn drop the brick's tables for that class
            $keep = array_map(static fn (array $c) => $c['classname'] . '.' . $c['fieldname'], $classes);
            foreach ($def->getClassDefinitions() as $old) {
                $name = self::classOf((string) $old['classname'])?->getName();
                if ($name !== null && !in_array($name . '.' . $old['fieldname'], $keep, true)) {
                    $classes[] = ['classname' => $name, 'fieldname' => (string) $old['fieldname'], 'deleted' => true];
                }
            }
            $def->setClassDefinitions($classes);
        }
        $def->save();

        return $removed;
    }

    public function delete(Fieldcollection\Definition|Objectbrick\Definition $def): void
    {
        if (!$def->isWritable()) {
            throw new ValidationFailed(['_' => 'This definition is defined in configuration files and cannot be deleted here.']);
        }
        $def->delete();
        // getByKey keeps definitions for the request
        RuntimeCache::set(($def instanceof Objectbrick\Definition ? 'objectbrick_' : 'fieldcollection_') . $def->getKey(), null);
    }

    public static function exportJson(Fieldcollection\Definition|Objectbrick\Definition $def): string
    {
        return $def instanceof Objectbrick\Definition ? Service::generateObjectBrickJson($def) : Service::generateFieldCollectionJson($def);
    }

    /** @return array<string, string> */
    public function keyErrors(string $kind, string $key): array
    {
        if (!preg_match(self::KEY, $key)) {
            return ['key' => 'Start with a letter; use letters, digits and underscores only (at most 63).'];
        }
        $probe = $kind === 'objectbricks' ? new Objectbrick\Definition() : new Fieldcollection\Definition();
        $probe->setKey($key);
        if ($probe->isForbiddenName()) {
            return ['key' => $this->i18n->trans('"%name%" is reserved by Catlyn.', ['%name%' => $key])];
        }
        // class files are named after the key, so keys differing only in case collide
        foreach ($this->all($kind) as $def) {
            if (strcasecmp((string) $def->getKey(), $key) === 0) {
                return ['key' => 'This key is taken.'];
            }
        }

        return [];
    }

    /**
     * Where an object brick may be used: class fields of type object bricks.
     *
     * @return array{0: list<array{classname: string, fieldname: string}>, 1: array<string, string>}
     */
    private function allowedIn(mixed $entries): array
    {
        $out = [];
        $errors = [];
        foreach (is_array($entries) ? array_values($entries) : [] as $i => $entry) {
            $class = self::classOf((string) ($entry['classname'] ?? ''));
            $field = (string) ($entry['fieldname'] ?? '');
            if (!$class) {
                $errors["classDefinitions.$i"] = 'Choose a class.';
            } elseif (!$class->getFieldDefinition($field) instanceof Objectbricks) {
                $errors["classDefinitions.$i"] = $this->i18n->trans('%class% has no object bricks field "%field%".', ['%class%' => (string) $class->getName(), '%field%' => $field]);
            } else {
                $out[$class->getName() . '.' . $field] = ['classname' => (string) $class->getName(), 'fieldname' => $field];
            }
        }

        return [array_values($out), $errors];
    }

    /** @return list<array{class: string, field: string}> */
    private function usage(Fieldcollection\Definition|Objectbrick\Definition $def): array
    {
        $out = [];
        if ($def instanceof Objectbrick\Definition) {
            foreach ($def->getClassDefinitions() as $cd) {
                $class = self::classOf((string) $cd['classname']);
                if ($class) {
                    $out[] = ['class' => (string) $class->getName(), 'field' => (string) $cd['fieldname']];
                }
            }

            return $out;
        }
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            foreach ($class->getFieldDefinitions() as $fd) {
                if ($fd instanceof Fieldcollections && in_array($def->getKey(), $fd->getAllowedTypes(), true)) {
                    $out[] = ['class' => (string) $class->getName(), 'field' => $fd->getName()];
                }
            }
        }

        return $out;
    }

    /** Bricks name classes by name; older ones by ID. */
    private static function classOf(string $nameOrId): ?ClassDefinition
    {
        return ClassDefinition::getByName($nameOrId) ?? ClassDefinition::getById($nameOrId);
    }

    /** @return list<Fieldcollection\Definition|Objectbrick\Definition> */
    private function all(string $kind): array
    {
        return $kind === 'objectbricks' ? (new Objectbrick\Definition\Listing())->load() : (new Fieldcollection\Definition\Listing())->load();
    }

    private static function tree(Fieldcollection\Definition|Objectbrick\Definition $def): ?array
    {
        $layout = $def->getLayoutDefinitions();

        return $layout ? json_decode(json_encode($layout, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR) : null;
    }

    private static function layout(array $tree): ?Layout
    {
        $layout = Service::generateLayoutTreeFromArray($tree, true);

        return $layout instanceof Layout ? $layout : null;
    }

    /** The root is a panel, as the classic admin saves it. */
    private static function root(array $node): array
    {
        return ['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => (string) ($node['name'] ?? 'catlyn_root')] + $node + ['children' => []];
    }
}
