<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Schema;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Tool;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\NestedFilterInterface;
use Vezo\CatlynWorkspaceBundle\Query\SystemFields;
use Vezo\CatlynWorkspaceBundle\Workflow\WorkflowService;

/**
 * Turns a class definition into the normalised JSON schema the workspace works from.
 * Nothing here knows about a specific class.
 */
class SchemaBuilder
{
    /** Bump when the schema shape changes, so cached copies are rebuilt. */
    public const FORMAT = 8;

    public function __construct(private FieldDescriber $describer, private FieldTypeRegistry $fieldTypes, private WorkflowService $workflows)
    {
    }

    public function build(ClassDefinition $class): array
    {
        $layout = $class->getLayoutDefinitions();
        ['layout' => $sections, 'fields' => $fields] = $layout ? $this->describer->tree($layout) : ['layout' => [], 'fields' => []];

        $system = $this->withWorkflow(SystemFields::schema(), $class->getName());

        return [
            'class' => [
                'id' => $class->getId(),
                'name' => $class->getName(),
                'title' => $class->getTitle() ?: $class->getName(),
                'icon' => $class->getIcon() ?: null,
                'modificationDate' => $class->getModificationDate(),
                'hasLocalizedFields' => $this->hasLocalized($fields),
            ],
            'locales' => Tool::getValidLanguages(),
            'fields' => $fields,
            'systemFields' => $system,
            // fields inside bricks, collections and the classification store; filter only
            'filterFields' => $layout ? $this->filterFields($layout) : [],
            'layout' => $sections,
        ];
    }

    /** "@workflow" follows the class's first workflow and is left out when there is none. */
    private function withWorkflow(array $system, string $className): array
    {
        $workflow = $this->workflows->forClass($className, false)[0] ?? null;
        if (!$workflow) {
            unset($system['@workflow']);

            return $system;
        }
        $system['@workflow']['config'] = [
            'workflow' => $workflow['name'],
            'initial' => $workflow['initial'],
            'options' => array_map(
                static fn (array $p) => ['value' => $p['place'], 'label' => $p['label'], 'color' => $p['color']],
                $workflow['places']
            ),
        ];

        return $system;
    }

    private function filterFields(Layout $layout): array
    {
        $out = [];
        foreach (FieldDescriber::definitions($layout) as [$fd]) {
            $type = $this->fieldTypes->get($fd);
            if ($type instanceof NestedFilterInterface) {
                $out += $type->filterFields($fd, $this->describer);
            }
        }

        return $out;
    }

    /**
     * Layout and field descriptions for any layout root, e.g. a custom layout,
     * where titles and visible/editable flags can differ from the main layout.
     *
     * @return array{layout: array, fields: array}
     */
    public function describeTree(Layout $root): array
    {
        return $this->describer->tree($root);
    }

    private function hasLocalized(array $fields): bool
    {
        foreach ($fields as $field) {
            if ($field['localized']) {
                return true;
            }
        }

        return false;
    }
}
