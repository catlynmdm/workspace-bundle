<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Version;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;
use Catlyn\Model\Version;
use Catlyn\Tool;
use Vezo\CatlynWorkspaceBundle\Detail\DetailContext;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectPresenter;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceLoader;

/**
 * Pimcore versions of an object and a field-level diff between two of them,
 * limited to the fields and languages the user may see.
 */
class VersionService
{
    private const LIMIT = 100;

    public function __construct(
        private ObjectPresenter $presenter,
        private FieldTypeRegistry $fieldTypes,
        private ReferenceLoader $references,
    ) {
    }

    public function list(Concrete $object): array
    {
        $listing = new Version\Listing();
        $listing->setCondition('cid = ? AND ctype = ?', [$object->getId(), 'object']);
        $listing->setOrderKey('id')->setOrder('DESC')->setLimit(self::LIMIT);

        $users = [];
        $out = [];
        foreach ($listing->load() as $version) {
            $uid = $version->getUserId();
            if ($uid && !array_key_exists($uid, $users)) {
                $user = User::getById($uid);
                $users[$uid] = $user ? (trim($user->getFirstname() . ' ' . $user->getLastname()) ?: $user->getName()) : '#' . $uid;
            }
            $out[] = [
                'id' => $version->getId(),
                'date' => $version->getDate(),
                'user' => $uid ? $users[$uid] : null,
                'note' => $version->getNote() ?: null,
                'public' => $version->isPublic(),
                'autoSave' => $version->isAutoSave(),
                'versionCount' => $version->getVersionCount(),
            ];
        }

        return $out;
    }

    public function find(Concrete $object, int $id): ?Version
    {
        $version = Version::getById($id);

        return $version && $version->getCtype() === 'object' && $version->getCid() === $object->getId() ? $version : null;
    }

    /** Changes from $from to $to (null = the current object); each with field, locale and both values. */
    public function diff(DetailContext $ctx, Version $from, ?Version $to): array
    {
        $old = $from->loadData();
        $new = $to ? $to->loadData() : $ctx->object;
        if (!$old instanceof Concrete || !$new instanceof Concrete) {
            return [];
        }

        $langs = DataObject\Service::getLanguagePermissions($ctx->object, $ctx->user, 'lView');
        $locales = $langs === null ? Tool::getValidLanguages() : array_keys($langs);

        $fallback = DataObject\Localizedfield::getGetFallbackValues();
        DataObject\Localizedfield::setGetFallbackValues(false);
        $changes = [];
        $refs = [];
        try {
            foreach ($ctx->fields as $name => $field) {
                if (!$field['access']['view'] || !$field['supported']) {
                    continue;
                }
                $definition = $this->presenter->definition($ctx->class, $name);
                if (!$definition) {
                    continue;
                }
                $type = $this->fieldTypes->get($definition);
                foreach ($field['localized'] ? $locales : [null] as $locale) {
                    $a = $type->getDetailValue($old, $definition, $locale);
                    $b = $type->getDetailValue($new, $definition, $locale);
                    if (json_encode($a) === json_encode($b)) {
                        continue;
                    }
                    $changes[] = ['field' => $name, 'locale' => $locale, 'from' => $a, 'to' => $b];
                    foreach ([$a, $b] as $value) {
                        foreach ($type->getReferences($value, $definition) as $kind => $ids) {
                            $refs[$kind] = array_merge($refs[$kind] ?? [], $ids);
                        }
                    }
                }
            }
        } finally {
            DataObject\Localizedfield::setGetFallbackValues($fallback);
        }

        if ($refs) {
            $map = $this->references->load($refs, $ctx->locale);
            foreach ($changes as &$change) {
                $definition = $this->presenter->definition($ctx->class, $change['field']);
                $type = $this->fieldTypes->get($definition);
                $change['from'] = $type->resolveReferences($change['from'], $definition, $map);
                $change['to'] = $type->resolveReferences($change['to'], $definition, $map);
            }
        }

        return $changes;
    }
}
