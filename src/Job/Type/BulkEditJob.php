<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job\Type;

use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;
use Catlyn\Tool;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectPresenter;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectWriter;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\Job\JobContext;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Sets, clears, adds to or removes from fields on many objects. Values go through
 * the same writer as the detail page, so field permissions and validation apply.
 */
class BulkEditJob extends AbstractObjectJob
{
    private const LIST_TYPES = ['multiselect', 'countrymultiselect', 'languagemultiselect', 'manyToManyObjectRelation', 'manyToManyRelation'];

    public function __construct(
        private ObjectPresenter $presenter,
        private ObjectWriter $writer,
        private FieldTypeRegistry $fieldTypes,
    ) {
    }

    public function name(): string
    {
        return 'bulk_edit';
    }

    public function permission(): string
    {
        return Permissions::BULK_EDIT;
    }

    /** Options: {changes: [{field, mode: set|clear|add|remove, value, locale?}], note?}. */
    public function validate(array $schema, array $options, User $user): array
    {
        $changes = [];
        foreach ((array) ($options['changes'] ?? []) as $change) {
            $name = (string) ($change['field'] ?? '');
            $field = $schema['fields'][$name] ?? null;
            if (!$field || empty($field['capabilities']['editable']) || ($field['capabilities']['bulkEditable'] ?? true) === false || !empty($field['noteditable'])) {
                throw new \InvalidArgumentException($this->i18n->trans('"%field%" cannot be bulk edited.', ['%field%' => $name]));
            }
            $mode = (string) ($change['mode'] ?? 'set');
            $isList = in_array($field['type'], self::LIST_TYPES, true);
            if (!in_array($mode, $isList ? ['set', 'clear', 'add', 'remove'] : ['set', 'clear'], true)) {
                throw new \InvalidArgumentException($this->i18n->trans('Mode "%mode%" is not possible for "%field%".', ['%mode%' => $mode, '%field%' => (string) $field['title']]));
            }
            $locale = $field['localized'] ? (string) ($change['locale'] ?? '') : null;
            if ($field['localized'] && !in_array($locale, Tool::getValidLanguages(), true)) {
                throw new \InvalidArgumentException($this->i18n->trans('"%field%" needs a language.', ['%field%' => (string) $field['title']]));
            }
            $changes[] = ['field' => $name, 'mode' => $mode, 'value' => $mode === 'clear' ? null : ($change['value'] ?? null), 'locale' => $locale];
        }
        if (!$changes) {
            throw new \InvalidArgumentException('No changes given.');
        }

        return ['changes' => $changes, 'note' => mb_substr(trim((string) ($options['note'] ?? '')), 0, 200) ?: 'Bulk edit in workspace'];
    }

    protected function process(Concrete $object, JobContext $ctx): void
    {
        $this->require($object, $ctx, 'save');
        $byLocale = [];
        foreach ($ctx->options()['changes'] as $change) {
            $byLocale[$change['locale'] ?? ''][] = $change;
        }
        foreach ($byLocale as $locale => $changes) {
            $detail = $this->presenter->context($object, $ctx->user, $locale !== '' ? $locale : null);
            $values = [];
            foreach ($changes as $change) {
                $values[$change['field']] = $this->newValue($object, $change, $locale !== '' ? $locale : null);
            }
            $this->writer->apply($detail, $values);
        }
        $this->writer->save($object, $ctx->user, $ctx->options()['note']);
    }

    private function newValue(Concrete $object, array $change, ?string $locale): mixed
    {
        if ($change['mode'] === 'set' || $change['mode'] === 'clear') {
            return $change['value'];
        }
        $definition = $this->presenter->definition($object->getClass(), $change['field']);
        $current = (array) ($this->fieldTypes->get($definition)->getDetailValue($object, $definition, $locale) ?? []);
        $given = (array) $change['value'];
        // relations compare by type and id, option lists by value
        $key = static fn ($v) => is_array($v) ? ($v['type'] ?? 'object') . ':' . (int) ($v['id'] ?? 0) : (string) $v;
        $givenKeys = array_map($key, $given);

        if ($change['mode'] === 'add') {
            $have = array_map($key, $current);
            foreach ($given as $i => $v) {
                if (!in_array($givenKeys[$i], $have, true)) {
                    $current[] = $v;
                }
            }

            return array_values($current);
        }

        return array_values(array_filter($current, static fn ($v) => !in_array($key($v), $givenKeys, true)));
    }
}
