<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Container;

use Catlyn\Model\DataObject\Classificationstore;

/** One key of one group in a classification store, seen as get()/set(). */
final class ClassificationKey
{
    public function __construct(private Classificationstore $store, private int $groupId, private int $keyId)
    {
    }

    public function get(string $name, ?string $language = null): mixed
    {
        return $this->store->getLocalizedKeyValue($this->groupId, $this->keyId, $language ?: 'default', true, true);
    }

    public function set(string $name, mixed $value, ?string $language = null): void
    {
        $this->store->setLocalizedKeyValue($this->groupId, $this->keyId, $value, $language ?: 'default');
    }
}
