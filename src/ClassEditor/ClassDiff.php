<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

/**
 * What a save would change. Removing a field, renaming it or changing its type drops
 * its stored values, so those are listed in dataLoss and need the user's confirmation.
 */
final class ClassDiff
{
    /**
     * @param array<string, string> $renames new field name => old name, as the editor tracked them
     *
     * @return array{settings: array, added: list<array>, removed: list<array>, renamed: list<array>, changed: list<array>, moved: list<array>, dataLoss: list<string>, empty: bool}
     */
    public static function compare(array $before, array $after, array $renames = []): array
    {
        $settings = [];
        $old = ClassDocument::settings($before);
        $new = ClassDocument::settings($after);
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            if (self::normalize($old[$key] ?? null) !== self::normalize($new[$key] ?? null)) {
                $settings[] = ['key' => $key, 'from' => $old[$key] ?? null, 'to' => $new[$key] ?? null];
            }
        }

        $oldFields = ClassDocument::fields($before['layoutDefinitions'] ?? null);
        $newFields = ClassDocument::fields($after['layoutDefinitions'] ?? null);
        $renames = array_filter($renames, static fn ($from, $to) => isset($oldFields[$from]) && isset($newFields[$to]) && !isset($newFields[$from]) && $from !== $to, ARRAY_FILTER_USE_BOTH);
        $renamedFrom = array_flip($renames);

        $added = $removed = $renamed = $changed = $moved = $dataLoss = [];
        foreach ($newFields as $name => $field) {
            $from = $renames[$name] ?? $name;
            if (!isset($oldFields[$from])) {
                $added[] = ['name' => $name, 'type' => $field['type'], 'localized' => $field['localized']];
                continue;
            }
            $prev = $oldFields[$from];
            if ($from !== $name) {
                $renamed[] = ['from' => $from, 'to' => $name, 'type' => $field['type']];
                $dataLoss[] = $from;
            }
            if ($prev['type'] !== $field['type'] || $prev['localized'] !== $field['localized']) {
                $changed[] = ['name' => $name, 'keys' => ['fieldtype'], 'from' => $prev['type'], 'to' => $field['type']];
                $dataLoss[] = $from;
                continue;
            }
            $keys = [];
            foreach (array_unique([...array_keys($prev['props']), ...array_keys($field['props'])]) as $key) {
                if ($key !== 'name' && self::normalize($prev['props'][$key] ?? null) !== self::normalize($field['props'][$key] ?? null)) {
                    $keys[] = $key;
                }
            }
            if ($keys) {
                $changed[] = ['name' => $name, 'keys' => $keys];
            }
            if ($prev['parent'] !== $field['parent']) {
                $moved[] = ['name' => $name, 'from' => $prev['parent'], 'to' => $field['parent']];
            }
        }
        foreach ($oldFields as $name => $field) {
            if (!isset($newFields[$name]) && !isset($renamedFrom[$name])) {
                $removed[] = ['name' => $name, 'type' => $field['type']];
                $dataLoss[] = $name;
            }
        }

        $dataLoss = array_values(array_unique($dataLoss));
        sort($dataLoss);
        $layoutChanged = self::normalize(self::shape($before['layoutDefinitions'] ?? null)) !== self::normalize(self::shape($after['layoutDefinitions'] ?? null));

        return [
            'settings' => $settings,
            'added' => $added,
            'removed' => $removed,
            'renamed' => $renamed,
            'changed' => $changed,
            'moved' => $moved,
            'layoutChanged' => $layoutChanged,
            'dataLoss' => $dataLoss,
            'empty' => !$settings && !$added && !$removed && !$renamed && !$changed && !$moved && !$layoutChanged,
        ];
    }

    /** The layout without data field settings, to notice moved panels and retitled tabs. */
    private static function shape(?array $node): mixed
    {
        if (!$node) {
            return null;
        }
        if (($node['datatype'] ?? null) === 'data' && ($node['fieldtype'] ?? null) !== 'localizedfields') {
            return $node['name'] ?? null;
        }
        $out = $node;
        $out['children'] = array_map(self::shape(...), array_values(array_filter($node['children'] ?? $node['childs'] ?? [], 'is_array')));
        unset($out['childs']);

        return $out;
    }

    /** Treats '' and null, 0 and '0' alike, so a form round trip is not a change. */
    private static function normalize(mixed $value): string
    {
        $clean = static function (mixed $v) use (&$clean): mixed {
            if (is_array($v)) {
                $v = array_map($clean, $v);
                if (!array_is_list($v)) {
                    ksort($v);
                }

                return $v;
            }

            return match (true) {
                $v === null, $v === '' => null,
                is_bool($v) => $v,
                is_int($v), is_float($v) => (string) $v,
                default => $v,
            };
        };

        return json_encode($clean($value), JSON_THROW_ON_ERROR);
    }
}
