import { useEffect, useMemo, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import type { ClassSchema, FieldSchema } from '../api/types';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { getFieldTypeUi } from '../fields/registry';
import { LocaleSelect } from '../components/Flag';

const LIST_TYPES = ['multiselect', 'countrymultiselect', 'languagemultiselect', 'manyToManyObjectRelation', 'manyToManyRelation'];

export interface BulkChange {
  field: string;
  mode: 'set' | 'clear' | 'add' | 'remove';
  value: unknown;
  locale?: string;
}

interface Props {
  open: boolean;
  schema: ClassSchema;
  count: number;
  locale: string;
  busy?: boolean;
  error?: string | null;
  onSubmit: (changes: BulkChange[], note: string) => void;
  onClose: () => void;
  /** Changes the dialog opens with, e.g. "add" on a relation. */
  initial?: BulkChange[];
}

/** Pick fields and what to do with them; values use the same editors as the detail page. */
export function BulkEditDialog({ open, schema, count, locale, busy, error, onSubmit, onClose, initial }: Props) {
  const i18n = useI18n();
  const { t } = i18n;
  const [changes, setChanges] = useState<BulkChange[]>([]);
  const [note, setNote] = useState('');
  useEffect(() => {
    if (open) {
      setChanges(initial ?? []);
      setNote('');
    }
  }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

  const fields = useMemo(
    () =>
      Object.values(schema.fields).filter(
        (f) => f.capabilities.editable && f.capabilities.bulkEditable !== false && !f.noteditable && f.supported !== false && !!getFieldTypeUi(f.type)?.editor,
      ),
    [schema.fields],
  );
  const unused = fields.filter((f) => !changes.some((c) => c.field === f.name));
  const set = (i: number, patch: Partial<BulkChange>) => setChanges(changes.map((c, j) => (j === i ? { ...c, ...patch } : c)));

  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-wide" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{t('bulk.editTitle', { count })}</Dialog.Title>
          <p className="muted">{t('bulk.editHint')}</p>
          <div className="bulk-changes">
            {changes.map((c, i) => {
              const field = schema.fields[c.field] as FieldSchema;
              const ui = getFieldTypeUi(field.type)!;
              const isList = LIST_TYPES.includes(field.type);
              return (
                <div key={c.field} className="bulk-change">
                  <div className="bulk-change-head">
                    <strong>{field.title}</strong>
                    <select className="input input-sm" aria-label={t('bulk.mode')} value={c.mode} onChange={(e) => set(i, { mode: e.target.value as BulkChange['mode'] })}>
                      <option value="set">{t('bulk.mode.set')}</option>
                      {isList && <option value="add">{t('bulk.mode.add')}</option>}
                      {isList && <option value="remove">{t('bulk.mode.remove')}</option>}
                      <option value="clear">{t('bulk.mode.clear')}</option>
                    </select>
                    {field.localized && (
                      <LocaleSelect small label={t('detail.language')} value={c.locale ?? bootstrap.locales[0]} onChange={(l) => set(i, { locale: l })} />
                    )}
                    <span className="grow" />
                    <button type="button" className="icon-btn icon-danger" aria-label={t('settings.remove', { name: field.title })} onClick={() => setChanges(changes.filter((_, j) => j !== i))}>
                      ×
                    </button>
                  </div>
                  {c.mode !== 'clear' &&
                    ui.editor!({ id: `bulk-${c.field}`, value: c.value, field, i18n, className: schema.class.name, locale: c.locale ?? locale, onChange: (v) => set(i, { value: v }) })}
                </div>
              );
            })}
          </div>
          <select
            className="input"
            value=""
            aria-label={t('bulk.addField')}
            onChange={(e) => {
              const f = schema.fields[e.target.value];
              if (f) setChanges([...changes, { field: f.name, mode: 'set', value: null, locale: f.localized ? locale : undefined }]);
            }}
          >
            <option value="">+ {t('bulk.addField')}</option>
            {unused.map((f) => (
              <option key={f.name} value={f.name}>
                {f.title}
              </option>
            ))}
          </select>
          <label className="field">
            <span>{t('history.note')}</span>
            <input className="input" value={note} placeholder={t('bulk.notePlaceholder')} onChange={(e) => setNote(e.target.value)} />
          </label>
          {error && <div className="form-error">{error}</div>}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>
              {t('common.cancel')}
            </button>
            <button type="button" className="btn btn-primary" disabled={busy || !changes.length} onClick={() => onSubmit(changes, note)}>
              {t('bulk.apply', { count })}
            </button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
