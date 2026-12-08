<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Data\BlockElement;
use Catlyn\Model\DataObject\Localizedfield;

/** One block row seen as get()/set(), so the normal field types can read and write it. */
final class BlockRow
{
    /**
     * @param array<string, BlockElement> $elements
     * @param array<string, array{0: \Catlyn\Model\DataObject\ClassDefinition\Data, 1: bool}> $definitions
     */
    public function __construct(
        public array $elements,
        private array $definitions,
        private Concrete $object,
        private string $blockName,
    ) {
    }

    public function get(string $name, ?string $language = null): mixed
    {
        if ($this->definitions[$name][1] ?? false) {
            $localized = ($this->elements['localizedfields'] ?? null)?->getData();

            return $localized instanceof Localizedfield ? $localized->getLocalizedValue($name, $language, true) : null;
        }

        return isset($this->elements[$name]) ? $this->elements[$name]->getData() : null;
    }

    public function set(string $name, mixed $value, ?string $language = null): void
    {
        [$fd, $localized] = $this->definitions[$name];
        if ($localized) {
            $element = $this->elements['localizedfields'] ??= new BlockElement('localizedfields', 'localizedfields', $this->newLocalized());
            $element->getData()->setLocalizedValue($name, $value, $language);
            $element->setNeedsRenewReferences(true);

            return;
        }
        $element = $this->elements[$name] ??= new BlockElement($name, $fd->getFieldtype(), null);
        $element->setData($value);
    }

    /** Pimcore finds the field definitions of block translations through this context. */
    private function newLocalized(): Localizedfield
    {
        $localized = new Localizedfield();
        $localized->setObject($this->object);
        $localized->setContext([
            'containerType' => 'block',
            'fieldname' => $this->blockName,
            'containerKey' => $this->blockName,
            'classId' => $this->object->getClassId(),
        ]);

        return $localized;
    }
}
