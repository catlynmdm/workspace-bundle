<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\FieldType\AbstractFieldType;
use Vezo\CatlynWorkspaceBundle\FieldType\Container\ObjectbricksType;
use Vezo\CatlynWorkspaceBundle\FieldType\FallbackFieldType;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\Type\TextType;

final class FieldTypeRegistryTest extends TestCase
{
    public function testResolvesByFieldtype(): void
    {
        $registry = Registry::create();

        self::assertInstanceOf(TextType::class, $registry->get(new Data\Input()));
        self::assertInstanceOf(TextType::class, $registry->get('textarea'));
        self::assertTrue($registry->isSupported('manyToManyObjectRelation'));
    }

    public function testUnknownTypesFallBackToReadOnly(): void
    {
        $registry = Registry::create();
        $type = $registry->get('somethingCustom');

        self::assertInstanceOf(FallbackFieldType::class, $type);
        self::assertFalse($registry->isSupported('somethingCustom'));
        self::assertFalse($type->getCapabilities(new Data\Input())['editable']);
    }

    public function testContainersGetTheRegistry(): void
    {
        $bricks = new ObjectbricksType();
        $registry = new FieldTypeRegistry([$bricks]);

        $prop = new \ReflectionProperty($bricks, 'registry');
        self::assertSame($registry, $prop->getValue($bricks));
    }

    public function testCustomTypeOverridesABuiltInOne(): void
    {
        // later registrations win, which is how a project replaces a built-in type
        $custom = new class extends AbstractFieldType {
            public function getTypes(): array
            {
                return ['input'];
            }
        };
        $registry = new FieldTypeRegistry([new TextType(), $custom]);

        self::assertSame($custom, $registry->get('input'));
        self::assertInstanceOf(TextType::class, $registry->get('textarea'));
    }

    public function testContainersAreNotGridOrBulkEditable(): void
    {
        $caps = Registry::create()->get('objectbricks')->getCapabilities(new Data\Objectbricks());

        self::assertFalse($caps['grid']);
        self::assertFalse($caps['bulkEditable']);
        self::assertTrue($caps['editable']);
    }
}
