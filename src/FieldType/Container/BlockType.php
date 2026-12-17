<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Vezo\CatlynWorkspaceBundle\Schema\FieldDescriber;

/** Blocks: repeatable rows with the same fields. Rows keep their index like collection items. */
class BlockType extends AbstractContainerType
{
    public function getTypes(): array
    {
        return ['block'];
    }

    public function describeContainer(Data $definition, FieldDescriber $describer, string $prefix): array
    {
        return $describer->tree($definition, $prefix) + [
            'maxItems' => $definition instanceof Data\Block ? ($definition->getMaxItems() ?: null) : null,
        ];
    }

    public function getDetailValue(Concrete $object, Data $definition, ?string $locale): mixed
    {
        $definitions = $this->definitionsFor($definition, null);
        $items = [];
        foreach ((array) ($this->read($object, $definition, $locale) ?? []) as $index => $row) {
            $items[] = [
                'index' => $index,
                'values' => $this->readValues($object, new BlockRow((array) $row, $definitions, $object, $definition->getName()), $definitions, $locale),
            ];
        }

        return ['items' => $items];
    }

    public function setDetailValue(Concrete $object, Data $definition, mixed $value, ?string $locale): void
    {
        $definitions = $this->definitionsFor($definition, null);
        $old = (array) ($this->read($object, $definition, $locale) ?? []);
        $max = $definition instanceof Data\Block ? (int) $definition->getMaxItems() : 0;

        $rows = [];
        foreach ($this->items($value) as $submitted) {
            $index = $submitted['index'] ?? null;
            $row = new BlockRow(is_int($index) && isset($old[$index]) ? (array) $old[$index] : [], $definitions, $object, $definition->getName());
            $this->writeValues($object, $row, $definitions, $submitted['values'] ?? [], $locale);
            $rows[] = $row->elements;
        }
        if ($max && count($rows) > $max) {
            throw new \InvalidArgumentException($this->text('At most %max% items are allowed.', ['%max%' => $max]));
        }

        $this->write($object, $definition, $rows ?: null, $locale);
    }

    protected function definitionsFor(Data $definition, ?string $type): array
    {
        return FieldDescriber::definitions($definition);
    }
}
