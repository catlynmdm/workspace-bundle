<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\FieldType;

use Vezo\CatlynWorkspaceBundle\FieldType\Container;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\Type;

/** The built-in types, wired the way the container does it. */
final class Registry
{
    public static function create(): FieldTypeRegistry
    {
        return new FieldTypeRegistry([
            new Type\TextType(), new Type\WysiwygType(), new Type\NumericType(), new Type\SelectType(),
            new Type\MultiselectType(), new Type\BooleanType(), new Type\DateType(), new Type\QuantityValueType(),
            new Type\ImageType(), new Type\RelationType(),
            new Container\ObjectbricksType(), new Container\FieldcollectionsType(), new Container\BlockType(),
            new Container\ClassificationstoreType(),
        ]);
    }
}
