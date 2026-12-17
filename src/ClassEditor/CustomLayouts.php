<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Cache\RuntimeCache;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\CustomLayout;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Model\DataObject\ClassDefinition\Service;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Custom layouts of a class: another arrangement of the class's own fields.
 * Fields keep their definition from the class; a layout may only change how
 * they look (OVERRIDES), leave them out, and group them in its own panels.
 */
final class CustomLayouts
{
    /** Field settings a custom layout may change. */
    public const OVERRIDES = ['title', 'tooltip', 'noteditable', 'invisible', 'width', 'height', 'labelWidth', 'labelAlign', 'style'];

    private const ID = '/^[A-Za-z0-9_-]{1,64}$/';

    public function __construct(private UiTranslator $i18n)
    {
    }

    /** @return list<array> */
    public function list(ClassDefinition $class): array
    {
        $out = [];
        foreach ($this->ofClass($class) as $layout) {
            $out[] = $this->summary($layout);
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    public function get(ClassDefinition $class, string $id): ?CustomLayout
    {
        $layout = CustomLayout::getById($id);

        return $layout && $layout->getClassId() === (string) $class->getId() ? $layout : null;
    }

    /** A new layout starts as a copy of the class layout or of another custom layout. */
    public function create(ClassDefinition $class, string $name, string $description, ?string $from, User $user, ?string $id = null): CustomLayout
    {
        $name = trim($name);
        $id = $id ?: $this->newId($name);
        $errors = $this->nameErrors($class, $name, null);
        if (!preg_match(self::ID, $id)) {
            $errors['id'] = 'Use letters, digits, - and _ only.';
        } elseif (CustomLayout::getById($id)) {
            $errors['id'] = 'A layout with this identifier exists already.';
        }
        // '0' (the class layout) is falsy, like no source at all
        $source = $from ? $this->get($class, $from) : null;
        if ($from && !$source) {
            $errors['from'] = 'The layout to copy does not exist.';
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $layout = CustomLayout::create(['name' => $name, 'description' => $description, 'userOwner' => $user->getId(), 'classId' => (string) $class->getId()]);
        $layout->setId($id);
        $tree = $source ? self::tree($source->getLayoutDefinitions()) : ClassDocument::export($class)['layoutDefinitions'] ?? [];
        $layout->setLayoutDefinitions($this->build($class, $tree));
        $layout->setUserModification($user->getId());
        $this->write($layout);

        return $layout;
    }

    /** @param array{name?: mixed, description?: mixed, default?: mixed, layoutDefinitions?: mixed, modificationDate?: mixed} $data */
    public function save(ClassDefinition $class, CustomLayout $layout, array $data, User $user): CustomLayout
    {
        if (isset($data['modificationDate']) && (int) $data['modificationDate'] !== (int) $layout->getModificationDate()) {
            throw new ValidationFailed(['_' => 'Someone else saved this layout meanwhile. Reload it and make your changes again.']);
        }
        $name = trim((string) ($data['name'] ?? $layout->getName()));
        $tree = is_array($data['layoutDefinitions'] ?? null) ? $data['layoutDefinitions'] : self::tree($layout->getLayoutDefinitions());
        $errors = $this->nameErrors($class, $name, $layout->getId()) + $this->treeErrors($class, $tree);
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        $layout->setName($name);
        $layout->setDescription((string) ($data['description'] ?? $layout->getDescription()));
        $layout->setLayoutDefinitions($this->build($class, $tree));
        $layout->setUserModification($user->getId());
        if (array_key_exists('default', $data)) {
            $this->setDefault($class, $layout, (bool) $data['default']);
        }
        $this->write($layout);

        return $layout;
    }

    public function delete(CustomLayout $layout): void
    {
        if (!$layout->isWriteable()) {
            throw new ValidationFailed(['_' => 'This layout is defined in configuration files and cannot be deleted here.']);
        }
        $layout->delete();
        // getById() keeps layouts for the whole process; a long-running worker would still find it
        RuntimeCache::set('customlayout_' . $layout->getId(), null);
    }

    public function document(CustomLayout $layout): array
    {
        return $this->summary($layout) + ['layoutDefinitions' => self::tree($layout->getLayoutDefinitions())];
    }

    /**
     * Problems of a layout tree: fields the class does not have, or a field shown twice.
     *
     * @return array<string, string> path => message
     */
    public function treeErrors(ClassDefinition $class, array $tree): array
    {
        $known = self::fieldTypes(ClassDocument::export($class)['layoutDefinitions'] ?? []);
        $errors = [];
        $seen = [];
        ClassDocument::each($tree, function (array $node, string $path) use ($known, &$errors, &$seen): void {
            if (($node['datatype'] ?? null) !== 'data') {
                return;
            }
            $name = (string) ($node['name'] ?? '');
            if (!isset($known[$name])) {
                $errors[$path . '.name'] = $this->i18n->trans('The class has no field "%name%". A custom layout can only show fields of its class.', ['%name%' => $name]);
            } elseif ($known[$name] !== ($node['fieldtype'] ?? null)) {
                $errors[$path . '.fieldtype'] = $this->i18n->trans('"%name%" is a %type% field in the class.', ['%name%' => $name, '%type%' => $known[$name]]);
            } elseif (isset($seen[strtolower($name)]) && $known[$name] !== 'localizedfields') {
                $errors[$path . '.name'] = $this->i18n->trans('"%name%" is in the layout twice.', ['%name%' => $name]);
            }
            $seen[strtolower($name)] = true;
        });

        return $errors;
    }

    /** A layout tree as an array, in the classic export format. */
    public static function tree(?Layout $root): array
    {
        if (!$root) {
            return [];
        }
        Service::setDoRemoveDynamicOptions(true);
        try {
            return json_decode(json_encode($root, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            Service::setDoRemoveDynamicOptions(false);
        }
    }

    /** Field types by name, including fields inside localized fields and blocks. */
    private static function fieldTypes(array $tree): array
    {
        $out = [];
        ClassDocument::each($tree, function (array $node) use (&$out): void {
            if (($node['datatype'] ?? null) === 'data') {
                $out[(string) ($node['name'] ?? '')] = (string) ($node['fieldtype'] ?? '');
            }
        });

        return $out;
    }

    /** Takes each field from the class and lays the allowed overrides on top, so a layout cannot redefine a field. */
    private function build(ClassDefinition $class, array $tree): ?Layout
    {
        $main = [];
        ClassDocument::each(ClassDocument::export($class)['layoutDefinitions'] ?? [], function (array $node) use (&$main): void {
            if (($node['datatype'] ?? null) === 'data') {
                unset($node['children'], $node['childs']);
                $main[(string) ($node['name'] ?? '')] = $node;
            }
        });
        $root = ['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'catlyn_root'] + $tree + ['children' => []];
        $layout = Service::generateLayoutTreeFromArray($this->merge($root, $main), true);

        return $layout instanceof Layout ? $layout : null;
    }

    private function merge(array $node, array $main): array
    {
        if (($node['datatype'] ?? null) === 'data' && isset($main[$node['name'] ?? ''])) {
            $merged = $main[$node['name']];
            foreach (self::OVERRIDES as $key) {
                if (array_key_exists($key, $node)) {
                    $merged[$key] = $node[$key];
                }
            }
            if (isset($node['children']) || isset($node['childs'])) {
                $merged['children'] = $node['children'] ?? $node['childs'];
            }
            $node = $merged;
        }
        if (is_array($node['children'] ?? null)) {
            $node['children'] = array_map(fn ($child) => is_array($child) ? $this->merge($child, $main) : $child, array_values($node['children']));
        }
        unset($node['childs']);

        return $node;
    }

    /** Only one layout of a class is the default. */
    private function setDefault(ClassDefinition $class, CustomLayout $layout, bool $default): void
    {
        if ($default) {
            foreach ($this->ofClass($class) as $other) {
                if ($other->getId() !== $layout->getId() && $other->getDefault()) {
                    $other->setDefault(false);
                    $this->write($other);
                }
            }
        }
        $layout->setDefault($default);
    }

    private function nameErrors(ClassDefinition $class, string $name, ?string $self): array
    {
        if ($name === '') {
            return ['name' => 'Enter a name.'];
        }
        foreach ($this->ofClass($class) as $other) {
            if ($other->getId() !== $self && strcasecmp($other->getName(), $name) === 0) {
                return ['name' => 'This class has a layout with this name already.'];
            }
        }

        return [];
    }

    /** @return list<CustomLayout> */
    private function ofClass(ClassDefinition $class): array
    {
        $listing = new CustomLayout\Listing();
        $id = (string) $class->getId();
        // ids with .brick. belong to object bricks, which keep their own layouts
        $listing->setFilter(static fn (CustomLayout $l) => $l->getClassId() === $id && !str_contains((string) $l->getId(), '.brick.'));

        return array_values($listing->getLayoutDefinitions());
    }

    private function summary(CustomLayout $layout): array
    {
        return [
            'id' => (string) $layout->getId(),
            'name' => $layout->getName(),
            'description' => $layout->getDescription(),
            'default' => $layout->getDefault(),
            'modificationDate' => (int) $layout->getModificationDate(),
            'writable' => $layout->isWriteable(),
        ];
    }

    private function newId(string $name): string
    {
        $base = substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_'), 0, 48) ?: 'layout';
        $id = $base;
        for ($i = 2; CustomLayout::getById($id); $i++) {
            $id = $base . '_' . $i;
        }

        return $id;
    }

    private function write(CustomLayout $layout): void
    {
        if (!$layout->isWriteable()) {
            throw new ValidationFailed(['_' => 'This layout is defined in configuration files and cannot be changed here.']);
        }
        $layout->save();
    }
}
