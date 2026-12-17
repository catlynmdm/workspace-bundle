<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Access;

use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\User;
use Catlyn\Model\User\Workspace\AbstractWorkspace;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * The rights of a user or role as plain arrays, and back. Reads and writes the same
 * fields and workspace rows as the classic admin, so both UIs always agree.
 */
final class AccessState
{
    public const TYPES = ['object', 'asset', 'document'];

    private const FLAGS = ['list', 'view', 'publish', 'delete', 'rename', 'create', 'settings', 'versions', 'properties'];

    /** @return list<string> */
    public static function flags(string $type): array
    {
        return $type === 'asset' ? self::FLAGS : [...self::FLAGS, 'save', 'unpublish'];
    }

    public static function read(User\UserRole $ur): array
    {
        $state = [
            'permissions' => self::sorted($ur->getPermissions()),
            'workspaces' => [],
            'classes' => self::sorted($ur->getClasses()),
            'docTypes' => self::sorted($ur->getDocTypes()),
            'perspectives' => self::sorted($ur->getPerspectives()),
            'translationLanguages' => [
                'view' => self::sorted($ur->getWebsiteTranslationLanguagesView()),
                'edit' => self::sorted($ur->getWebsiteTranslationLanguagesEdit()),
            ],
        ];
        foreach (self::TYPES as $type) {
            $state['workspaces'][$type] = array_map(
                static fn (AbstractWorkspace $ws) => self::row($type, $ws),
                self::workspaces($ur, $type)
            );
            usort($state['workspaces'][$type], static fn (array $a, array $b) => strcmp($a['path'], $b['path']));
        }
        if ($ur instanceof User) {
            $state['admin'] = $ur->isAdmin();
            $state['active'] = $ur->isActive();
            $state['roles'] = array_map('intval', $ur->getRoles());
            sort($state['roles']);
        }

        return $state;
    }

    /**
     * Applies the keys present in $data; missing keys keep their value. Returns the new state.
     *
     * @throws ValidationFailed
     */
    public static function write(User\UserRole $ur, array $data, array $known, UiTranslator $i18n): array
    {
        $errors = [];

        if (array_key_exists('permissions', $data)) {
            $keys = self::strings($data['permissions']);
            if ($unknown = array_diff($keys, $known['permissions'])) {
                $errors['permissions'] = $i18n->trans('Unknown permission: %names%', ['%names%' => implode(', ', $unknown)]);
            } else {
                $ur->setAllAclToFalse();
                foreach ($keys as $key) {
                    $ur->setPermission($key, true);
                }
            }
        }
        if (array_key_exists('classes', $data)) {
            $ids = self::strings($data['classes']);
            if ($unknown = array_diff($ids, $known['classes'])) {
                $errors['classes'] = $i18n->trans('Unknown class: %names%', ['%names%' => implode(', ', $unknown)]);
            }
            $ur->setClasses($ids);
        }
        if (array_key_exists('docTypes', $data)) {
            $ur->setDocTypes(self::strings($data['docTypes']));
        }
        if (array_key_exists('perspectives', $data)) {
            $ur->setPerspectives(self::strings($data['perspectives']));
        }
        if (isset($data['translationLanguages']) && is_array($data['translationLanguages'])) {
            $tl = $data['translationLanguages'];
            if (array_key_exists('view', $tl)) {
                $ur->setWebsiteTranslationLanguagesView(self::strings($tl['view']));
            }
            if (array_key_exists('edit', $tl)) {
                $ur->setWebsiteTranslationLanguagesEdit(self::strings($tl['edit']));
            }
        }
        if (isset($data['workspaces']) && is_array($data['workspaces'])) {
            foreach (self::TYPES as $type) {
                if (array_key_exists($type, $data['workspaces'])) {
                    $rows = self::workspaceRows($ur, $type, (array) $data['workspaces'][$type], $errors, $i18n);
                    match ($type) {
                        'object' => $ur->setWorkspacesObject(array_filter($rows, static fn ($w) => $w instanceof User\Workspace\DataObject)),
                        'asset' => $ur->setWorkspacesAsset(array_filter($rows, static fn ($w) => $w instanceof User\Workspace\Asset)),
                        'document' => $ur->setWorkspacesDocument(array_filter($rows, static fn ($w) => $w instanceof User\Workspace\Document)),
                    };
                }
            }
        }
        if ($ur instanceof User && array_key_exists('roles', $data)) {
            $ids = array_values(array_unique(array_map('intval', (array) $data['roles'])));
            if ($unknown = array_diff($ids, $known['roles'])) {
                $errors['roles'] = $i18n->trans('Unknown role: %names%', ['%names%' => implode(', ', $unknown)]);
            }
            $ur->setRoles($ids);
        }

        if ($errors) {
            throw new ValidationFailed($errors);
        }

        return self::read($ur);
    }

    /** @return list<AbstractWorkspace> */
    private static function workspaces(User\UserRole $ur, string $type): array
    {
        return array_values(array_filter(
            $ur->{'getWorkspaces' . ucfirst($type)}(),
            static fn ($ws) => $ws instanceof AbstractWorkspace
        ));
    }

    private static function row(string $type, AbstractWorkspace $ws): array
    {
        $element = ElementService::getElementById($type, $ws->getCid());
        $row = ['path' => $element ? $element->getRealFullPath() : $ws->getCpath()];
        foreach (self::flags($type) as $flag) {
            $row[$flag] = (bool) $ws->{'get' . ucfirst($flag)}();
        }
        if ($ws instanceof User\Workspace\DataObject) {
            $row['lView'] = self::csv($ws->getLView());
            $row['lEdit'] = self::csv($ws->getLEdit());
            $row['layouts'] = self::csv($ws->getLayouts());
        }

        return $row;
    }

    /** @return list<AbstractWorkspace> */
    private static function workspaceRows(User\UserRole $ur, string $type, array $rows, array &$errors, UiTranslator $i18n): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $path = is_array($row) ? trim((string) ($row['path'] ?? '')) : '';
            $element = $path !== '' ? ElementService::getElementByPath($type, $path) : null;
            if (!$element) {
                $errors["workspaces.$type.$i"] = $i18n->trans(match ($type) {
                    'object' => 'No object at "%path%".',
                    'asset' => 'No asset at "%path%".',
                    default => 'No document at "%path%".',
                }, ['%path%' => $path]);
                continue;
            }
            $path = $element->getRealFullPath();
            if (isset($seen[$path])) {
                $errors["workspaces.$type.$i"] = $i18n->trans('"%path%" is listed twice.', ['%path%' => $path]);
                continue;
            }
            $seen[$path] = true;

            $class = '\\Catlyn\\Model\\User\\Workspace\\' . ElementService::getBaseClassNameForElement($type);
            /** @var AbstractWorkspace $ws */
            $ws = new $class();
            foreach (self::flags($type) as $flag) {
                $ws->{'set' . ucfirst($flag)}(!empty($row[$flag]));
            }
            if ($ws instanceof User\Workspace\DataObject) {
                $ws->setLView(self::strings($row['lView'] ?? []) ? implode(',', self::strings($row['lView'])) : null);
                $ws->setLEdit(self::strings($row['lEdit'] ?? []) ? implode(',', self::strings($row['lEdit'])) : null);
                $ws->setLayouts(self::strings($row['layouts'] ?? []) ? implode(',', self::strings($row['layouts'])) : null);
            }
            $ws->setCid($element->getId());
            $ws->setCpath($path);
            $ws->setUserId((int) $ur->getId());
            $out[] = $ws;
        }

        return $out;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        $list = array_map(static fn ($v) => trim((string) $v), is_array($value) ? $value : []);

        return array_values(array_unique(array_filter($list, static fn (string $v) => $v !== '')));
    }

    /** @return list<string> */
    private static function csv(?string $value): array
    {
        return self::strings(explode(',', (string) $value));
    }

    /** @return list<string> */
    private static function sorted(array $list): array
    {
        $list = self::strings($list);
        sort($list);

        return $list;
    }
}
