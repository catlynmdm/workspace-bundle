import { useState } from 'react';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { useClassWorkflows, useStartJob } from '../api/hooks';
import type { ClassSchema, JobSelection } from '../api/types';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { ActionDialog } from './ActionDialog';
import { BulkEditDialog, type BulkChange } from './BulkEditDialog';
import { canBulkEdit, canExport } from './permissions';

interface Props {
  schema: ClassSchema;
  count: number;
  selection: JobSelection;
  locale: string;
  exportFields: string[];
  /** Offered when the whole page is selected but more objects match. */
  selectAll?: { total: number; onSelect: () => void } | null;
  onClear: () => void;
  onStarted: () => void;
}

const RELATION_LISTS = ['manyToManyObjectRelation', 'manyToManyRelation'];

type Pending = { kind: 'publish' | 'unpublish' } | { kind: 'transition'; workflow: string; transition: string; label: string; required: boolean } | null;

/** Actions for the selected rows; each one starts a background job. */
export function BulkBar({ schema, count, selection, locale, exportFields, selectAll, onClear, onStarted }: Props) {
  const { t, number } = useI18n();
  const className = schema.class.name;
  const start = useStartJob(className);
  const workflows = useClassWorkflows(canBulkEdit() ? className : undefined);
  const [editing, setEditing] = useState<BulkChange[] | null>(null);
  // relation lists get a shortcut, e.g. "Add to Categories"
  const relations = Object.values(schema.fields).filter(
    (f) => RELATION_LISTS.includes(f.type) && f.capabilities.editable && f.capabilities.bulkEditable !== false && !f.noteditable,
  );
  const addTo = (field: string) => setEditing([{ field, mode: 'add', value: [] }]);
  const [pending, setPending] = useState<Pending>(null);

  const run = (type: string, options: Record<string, unknown>) =>
    start.mutateAsync({ type, selection, options }).then(() => {
      setEditing(null);
      setPending(null);
      onStarted();
    }, () => undefined); // the error shows in the dialog

  return (
    <div className="bulk-bar" role="region" aria-label={t('bulk.region')}>
      <strong>{t('bulk.selected', { count: number(count) })}</strong>
      {selectAll && (
        <button type="button" className="btn-link" onClick={selectAll.onSelect}>
          {t('bulk.selectAll', { count: number(selectAll.total) })}
        </button>
      )}
      <span className="grow" />
      {canBulkEdit() && (
        <>
          <button type="button" className="btn btn-sm" onClick={() => setEditing([])}>
            <Icon name="edit" size={14} /> {t('bulk.edit')}
          </button>
          {relations.length === 1 && (
            <button type="button" className="btn btn-sm" onClick={() => addTo(relations[0].name)}>
              <Icon name="plus" size={14} /> {t('bulk.addTo', { name: relations[0].title })}
            </button>
          )}
          {relations.length > 1 && (
            <Dropdown.Root>
              <Dropdown.Trigger className="btn btn-sm">
                <Icon name="plus" size={14} /> {t('bulk.addToMenu')} <Icon name="chevronDown" size={14} />
              </Dropdown.Trigger>
              <Dropdown.Portal>
                <Dropdown.Content className="menu" align="end" sideOffset={6}>
                  {relations.map((f) => (
                    <Dropdown.Item key={f.name} className="menu-item" onSelect={() => addTo(f.name)}>
                      {f.title}
                    </Dropdown.Item>
                  ))}
                </Dropdown.Content>
              </Dropdown.Portal>
            </Dropdown.Root>
          )}
          <button type="button" className="btn btn-sm" onClick={() => setPending({ kind: 'publish' })}>
            {t('detail.publish')}
          </button>
          <button type="button" className="btn btn-sm" onClick={() => setPending({ kind: 'unpublish' })}>
            {t('detail.unpublish')}
          </button>
          {!!workflows.data?.length && (
            <Dropdown.Root>
              <Dropdown.Trigger className="btn btn-sm">
                {t('workflow.actions')} <Icon name="chevronDown" size={14} />
              </Dropdown.Trigger>
              <Dropdown.Portal>
                <Dropdown.Content className="menu" align="end" sideOffset={6}>
                  {workflows.data.map((w) => (
                    <Dropdown.Group key={w.name}>
                      {workflows.data!.length > 1 && <div className="menu-head">{w.label}</div>}
                      {w.transitions.map((tr) => (
                        <Dropdown.Item
                          key={tr.name}
                          className="menu-item"
                          onSelect={() => setPending({ kind: 'transition', workflow: w.name, transition: tr.name, label: tr.label, required: tr.commentRequired })}
                        >
                          {tr.label}
                        </Dropdown.Item>
                      ))}
                    </Dropdown.Group>
                  ))}
                </Dropdown.Content>
              </Dropdown.Portal>
            </Dropdown.Root>
          )}
        </>
      )}
      {canExport() && (
        <Dropdown.Root>
          <Dropdown.Trigger className="btn btn-sm">
            <Icon name="download" size={14} /> {t('export.title')}
          </Dropdown.Trigger>
          <Dropdown.Portal>
            <Dropdown.Content className="menu" align="end" sideOffset={6}>
              {(['csv', 'xlsx'] as const).map((f) => (
                <Dropdown.Item key={f} className="menu-item" onSelect={() => run('export', { format: f, fields: exportFields })}>
                  {t(`export.${f}`)}
                </Dropdown.Item>
              ))}
            </Dropdown.Content>
          </Dropdown.Portal>
        </Dropdown.Root>
      )}
      <button type="button" className="icon-btn" aria-label={t('bulk.clear')} onClick={onClear}>
        <Icon name="close" size={16} />
      </button>

      <BulkEditDialog
        open={!!editing}
        initial={editing ?? undefined}
        schema={schema}
        count={count}
        locale={locale}
        busy={start.isPending}
        error={start.error?.message}
        onClose={() => setEditing(null)}
        onSubmit={(changes, note) => run('bulk_edit', { changes, note })}
      />
      <ActionDialog
        open={!!pending}
        title={
          pending?.kind === 'transition'
            ? pending.label
            : pending?.kind === 'publish'
              ? t('bulk.publishTitle', { count: number(count) })
              : t('bulk.unpublishTitle', { count: number(count) })
        }
        confirm={pending?.kind === 'transition' ? pending.label : pending?.kind === 'publish' ? t('detail.publish') : t('detail.unpublish')}
        note={pending?.kind === 'transition' ? (pending.required ? 'required' : 'optional') : undefined}
        busy={start.isPending}
        error={start.error?.message}
        onClose={() => setPending(null)}
        onConfirm={(note) =>
          pending?.kind === 'transition'
            ? run('transition', { workflow: pending.workflow, transition: pending.transition, note })
            : run('publish', { published: pending?.kind === 'publish' })
        }
      >
        <p className="muted">{t('bulk.confirmHint', { count: number(count) })}</p>
      </ActionDialog>
    </div>
  );
}
