<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Detail;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;

/**
 * Everything decided once per request for one object: which layout the user gets,
 * what they may do, and per field whether it can be seen and edited.
 */
final class DetailContext
{
    public function __construct(
        public readonly Concrete $object,
        public readonly User $user,
        public readonly ClassDefinition $class,
        public readonly array $schema,
        public readonly array $config,
        public readonly string $locale,
        public readonly string $layoutId,
        /** @var array<string, string> id => name */
        public readonly array $layouts,
        public readonly array $layout,
        /** @var array<string, array> field descriptions incl. "access" */
        public readonly array $fields,
        /** @var array<string, bool> */
        public readonly array $permissions,
    ) {
    }

    public function canView(string $field): bool
    {
        return !empty($this->fields[$field]['access']['view']);
    }

    public function canEdit(string $field): bool
    {
        return !empty($this->fields[$field]['access']['edit']);
    }
}
