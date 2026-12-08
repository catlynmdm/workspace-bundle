<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Schema;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Vezo\CatlynWorkspaceBundle\FieldType\ContainerFieldTypeInterface;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;

/**
 * Describes fields and layout trees. Used for classes and, recursively, for the inside of
 * bricks, field collections and blocks; their fields get a path name like "specs.Battery.capacity".
 */
class FieldDescriber
{
    public function __construct(private FieldTypeRegistry $fieldTypes)
    {
    }

    /** @return array{layout: array, fields: array} */
    public function tree(Data|Layout $root, string $prefix = '', bool $localized = false): array
    {
        $fields = [];
        $layout = $this->walk($root, $fields, $localized, $prefix);

        return ['layout' => $layout, 'fields' => $fields];
    }

    public function field(Data $fd, bool $localized, string $prefix = ''): array
    {
        $type = $this->fieldTypes->get($fd);

        $field = [
            'name' => $prefix . $fd->getName(),
            'type' => $fd->getFieldtype(),
            'title' => $fd->getTitle() ?: $fd->getName(),
            'tooltip' => $fd->getTooltip() ?: null,
            'mandatory' => (bool) $fd->getMandatory(),
            'localized' => $localized,
            'noteditable' => (bool) $fd->getNoteditable(),
            'invisible' => (bool) $fd->getInvisible(),
            'width' => method_exists($fd, 'getWidth') ? ($fd->getWidth() ?: null) : null,
            'supported' => $this->fieldTypes->isSupported($fd),
            'capabilities' => $type->getCapabilities($fd) + ['searchable' => (bool) $type->getSearchColumns($fd)],
            'filterWidgets' => $type->getFilterWidgets($fd),
            'config' => $type instanceof ContainerFieldTypeInterface
                ? $type->describeContainer($fd, $this, $prefix . $fd->getName() . '.')
                : $type->describe($fd),
        ];

        if ($fd instanceof Data\Relations\AbstractRelations) {
            $field['relation'] = [
                'objects' => (bool) $fd->getObjectsAllowed(),
                'assets' => (bool) $fd->getAssetsAllowed(),
                'documents' => (bool) $fd->getDocumentsAllowed(),
                'classes' => array_values(array_map(static fn ($c) => $c['classes'] ?? $c, $fd->getClasses() ?: [])),
            ];
        }

        return $field;
    }

    /**
     * Field definitions under a layout root by name, looking into layouts and localized
     * fields but not into nested containers. Values are [definition, localized].
     *
     * @return array<string, array{0: Data, 1: bool}>
     */
    public static function definitions(Data|Layout $root, bool $localized = false): array
    {
        $out = [];
        foreach ($root->getChildren() as $child) {
            if ($child instanceof Data\Localizedfields) {
                $out += self::definitions($child, true);
            } elseif ($child instanceof Data) {
                $out[$child->getName()] = [$child, $localized];
            } elseif ($child instanceof Layout) {
                $out += self::definitions($child, $localized);
            }
        }

        return $out;
    }

    private function walk(Data|Layout $node, array &$fields, bool $localized, string $prefix): array
    {
        $out = [];
        foreach ($node->getChildren() as $child) {
            if ($child instanceof Data\Localizedfields) {
                // localized fields keep their own layout; flatten it into the parent
                array_push($out, ...$this->walk($child, $fields, true, $prefix));
                continue;
            }
            if ($child instanceof Data) {
                $fields[$child->getName()] = $this->field($child, $localized, $prefix);
                $out[] = ['kind' => 'field', 'field' => $child->getName()];
                continue;
            }
            if ($child instanceof Layout) {
                $out[] = $this->layoutNode($child, $fields, $localized, $prefix);
            }
        }

        return $out;
    }

    private function layoutNode(Layout $layout, array &$fields, bool $localized, string $prefix): array
    {
        $kind = match (true) {
            $layout instanceof Layout\Tabpanel => 'tabpanel',
            $layout instanceof Layout\Accordion => 'accordion',
            $layout instanceof Layout\Fieldset => 'fieldset',
            $layout instanceof Layout\Region => 'region',
            $layout instanceof Layout\Fieldcontainer => 'fieldcontainer',
            $layout instanceof Layout\Text => 'text',
            $layout instanceof Layout\Panel => 'panel',
            default => 'container',
        };

        $node = [
            'kind' => $kind,
            'name' => $layout->getName(),
            'title' => $layout->getTitle() ?: null,
            'icon' => method_exists($layout, 'getIcon') ? ($layout->getIcon() ?: null) : null,
        ];
        if ($layout instanceof Layout\Text) {
            $node['html'] = $layout->getHtml();
        }
        if ($layout->getChildren()) {
            $node['children'] = $this->walk($layout, $fields, $localized, $prefix);
        }

        return $node;
    }
}
