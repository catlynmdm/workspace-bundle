<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;

class FieldTypeRegistry
{
    /** @var array<string, FieldTypeInterface> */
    private array $byType = [];

    private FallbackFieldType $fallback;

    /** @param iterable<FieldTypeInterface> $types */
    public function __construct(iterable $types)
    {
        $this->fallback = new FallbackFieldType();
        foreach ($types as $type) {
            foreach ($type->getTypes() as $name) {
                $this->byType[$name] = $type;
            }
            if ($type instanceof RegistryAwareInterface) {
                $type->setRegistry($this);
            }
        }
    }

    public function get(Data|string $definition): FieldTypeInterface
    {
        $name = is_string($definition) ? $definition : $definition->getFieldtype();

        return $this->byType[$name] ?? $this->fallback;
    }

    public function isSupported(Data|string $definition): bool
    {
        $name = is_string($definition) ? $definition : $definition->getFieldtype();

        return isset($this->byType[$name]);
    }

    /** @return string[] */
    public function getSupportedTypes(): array
    {
        return array_keys($this->byType);
    }
}
