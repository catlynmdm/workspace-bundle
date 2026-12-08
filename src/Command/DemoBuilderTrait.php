<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Layout;

/** Small helpers for building demo class definitions. */
trait DemoBuilderTrait
{
    private function root(array $children): Layout\Panel
    {
        $root = $this->field(new Layout\Panel(), ['name' => 'catlyn_root']);
        foreach ($children as $c) {
            $root->addChild($c);
        }

        return $root;
    }

    private function panel(string $name, string $title): Layout\Panel
    {
        return $this->field(new Layout\Panel(), ['name' => $name, 'title' => $title]);
    }

    private function input(string $name, string $title, bool $mandatory = false): Data\Input
    {
        return $this->field(new Data\Input(), ['name' => $name, 'title' => $title, 'mandatory' => $mandatory]);
    }

    private function textarea(string $name, string $title): Data\Textarea
    {
        return $this->field(new Data\Textarea(), ['name' => $name, 'title' => $title]);
    }

    private function select(string $name, string $title, array $options): Data\Select
    {
        return $this->field(new Data\Select(), ['name' => $name, 'title' => $title, 'options' => $this->options($options)]);
    }

    /**
     * @template T of object
     * @param T $field
     * @return T
     */
    private function field(object $field, array $props): object
    {
        foreach ($props as $prop => $value) {
            $field->{'set' . ucfirst($prop)}($value);
        }

        return $field;
    }

    private function options(array $options): array
    {
        $out = [];
        foreach ($options as $value => $label) {
            $out[] = ['key' => $label, 'value' => (string) $value];
        }

        return $out;
    }
}
