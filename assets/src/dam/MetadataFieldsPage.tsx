import { useState } from 'react';
import { Link } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { ErrorState } from '../components/States';
import { useToast } from '../access/ui';
import { useFieldActions, useMetadataFields } from './api';
import { DamIcon } from './icons';
import { useDamText, type DamKey } from './text';
import type { MetaFieldDef, MetaFieldInput } from './types';
import './dam.css';

/** The custom metadata fields assets carry: add, change and delete them, grouped as shown on assets. */
export function MetadataFieldsPage() {
  const d = useDamText();
  const toast = useToast();
  const q = useMetadataFields();
  const { remove } = useFieldActions();
  const [editing, setEditing] = useState<MetaFieldDef | 'new' | null>(null);
  const [deleting, setDeleting] = useState<MetaFieldDef | null>(null);
  const fields = q.data?.fields ?? [];
  const canEdit = !!q.data?.canEdit;
  const groups = [...new Set(fields.map((f) => f.group ?? ''))];
  const typeLabel = (t: string) => d(`fields.type.${t}` as DamKey) || t;

  return (
    <div className="page dam-page dam-fields-page">
      <nav className="dam-crumbs" aria-label={d('folders')}>
        <Link to="/assets">{d('all')}</Link>
        <span className="dam-crumb-sep" aria-hidden>›</span>
        <span aria-current="page">{d('fields.title')}</span>
      </nav>
      <div className="page-head">
        <div>
          <h1>{d('fields.title')}</h1>
          <p className="muted">{d('fields.subtitle')}</p>
        </div>
        <div className="head-actions">
          <Link className="btn" to="/assets/upload"><DamIcon name="upload" /> {d('upload')}</Link>
          {canEdit && <button type="button" className="btn btn-primary" onClick={() => setEditing('new')}>+ {d('fields.add')}</button>}
        </div>
      </div>

      {q.isError && <ErrorState message={q.error.message} onRetry={() => void q.refetch()} />}
      {q.data && !canEdit && <p className="dam-note">{d('fields.readOnly')}</p>}
      {q.data && (
        <p className="muted small">
          {d('fields.count', { n: fields.length })} · {d('fields.requiredCount', { n: fields.filter((f) => f.required).length })}
        </p>
      )}
      {q.data && !fields.length && <div className="dam-empty"><p>{d('fields.none')}</p></div>}

      {groups.map((g) => (
        <section key={g} className="panel dam-fields">
          <h2 className="dam-h">{g || d('fields.ungrouped')}</h2>
          <table className="dam-table">
            <thead>
              <tr>
                <th scope="col">{d('fields.name')}</th>
                <th scope="col">{d('fields.type')}</th>
                <th scope="col">{d('fields.assetType')}</th>
                <th scope="col">{d('fields.description')}</th>
                <th scope="col"><span className="sr-only">{d('fields.edit')}</span></th>
              </tr>
            </thead>
            <tbody>
              {fields.filter((f) => (f.group ?? '') === g).map((f) => (
                <tr key={f.id}>
                  <td>
                    <span className="mono">{f.name}</span>
                    {f.required && <> <span className="dam-req">{d('required')}</span></>}
                  </td>
                  <td>
                    {typeLabel(f.type)}
                    {f.type === 'select' && <span className="muted small"> · {d('fields.options.n', { n: f.options.length })}</span>}
                  </td>
                  <td>{f.assetType ? d(`type.${f.assetType}` as DamKey) : <span className="muted">{d('fields.allTypes')}</span>}</td>
                  <td className="muted small">{f.description}</td>
                  <td className="dam-fields-act">
                    {canEdit && (
                      <>
                        <button type="button" className="btn btn-sm" onClick={() => setEditing(f)}>{d('edit')}</button>
                        <button type="button" className="icon-btn" aria-label={d('fields.delete')} title={d('fields.delete')} onClick={() => setDeleting(f)}>
                          <DamIcon name="x" size={14} />
                        </button>
                      </>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      ))}

      {editing && q.data && (
        <FieldDialog field={editing === 'new' ? null : editing} types={q.data.types} assetTypes={q.data.assetTypes}
          groups={groups.filter(Boolean)} onClose={() => setEditing(null)} />
      )}
      {deleting && (
        <Dialog.Root open onOpenChange={(o) => !o && setDeleting(null)}>
          <Dialog.Portal>
            <Dialog.Overlay className="overlay" />
            <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
              <Dialog.Title className="dialog-title">{d('fields.delete')}</Dialog.Title>
              <p>{d('fields.deleteConfirm', { name: deleting.name })}</p>
              {remove.error && <p className="form-error" role="alert">{remove.error.message}</p>}
              <div className="dialog-actions">
                <button type="button" className="btn" onClick={() => setDeleting(null)}>{d('common.cancel')}</button>
                <button type="button" className="btn btn-danger" disabled={remove.isPending}
                  onClick={() => remove.mutate(deleting.id, { onSuccess: () => { setDeleting(null); toast.show(d('fields.deleted')); } })}>
                  {d('fields.delete')}
                </button>
              </div>
            </Dialog.Content>
          </Dialog.Portal>
        </Dialog.Root>
      )}
    </div>
  );
}

function FieldDialog({ field, types, assetTypes, groups, onClose }: {
  field: MetaFieldDef | null; types: string[]; assetTypes: string[]; groups: string[]; onClose: () => void;
}) {
  const d = useDamText();
  const toast = useToast();
  const { save } = useFieldActions();
  const [v, setV] = useState<MetaFieldInput>(field ?? { name: '', type: 'input', group: null, description: null, options: [], assetType: null, required: false });
  const [options, setOptions] = useState((field?.options ?? []).join('\n'));
  const errors = save.error instanceof ApiError ? (save.error.body as { errors?: Record<string, string> } | undefined)?.errors : undefined;
  const set = (p: Partial<MetaFieldInput>) => setV((x) => ({ ...x, ...p }));
  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    save.mutate({ id: field?.id ?? null, input: { ...v, options: options.split('\n').map((o) => o.trim()).filter(Boolean) } }, {
      onSuccess: () => { toast.show(d('fields.saved')); onClose(); },
    });
  };
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{field ? d('fields.edit') : d('fields.add')}</Dialog.Title>
          <form className="stack" onSubmit={submit}>
            <label className="field">
              <span>{d('fields.name')}</span>
              <input className="input mono" value={v.name} required autoFocus pattern="[a-z][a-z0-9_]*" maxLength={60}
                onChange={(e) => set({ name: e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, '_') })} />
              <small className="muted">{d('fields.nameHint')}</small>
              {errors?.name && <span className="form-error">{errors.name}</span>}
            </label>
            <div className="dam-fields-row">
              <label className="field">
                <span>{d('fields.type')}</span>
                <select className="input" value={v.type} onChange={(e) => set({ type: e.target.value })}>
                  {types.map((t) => <option key={t} value={t}>{d(`fields.type.${t}` as DamKey) || t}</option>)}
                </select>
              </label>
              <label className="field">
                <span>{d('fields.assetType')}</span>
                <select className="input" value={v.assetType ?? ''} onChange={(e) => set({ assetType: e.target.value || null })}>
                  <option value="">{d('fields.allTypes')}</option>
                  {assetTypes.map((t) => <option key={t} value={t}>{d(`type.${t}` as DamKey)}</option>)}
                </select>
              </label>
            </div>
            {v.type === 'select' && (
              <label className="field">
                <span>{d('fields.options')}</span>
                <textarea className="input" rows={5} value={options} onChange={(e) => setOptions(e.target.value)} />
                <small className="muted">{d('fields.optionsHint')}</small>
                {errors?.options && <span className="form-error">{errors.options}</span>}
              </label>
            )}
            <label className="field">
              <span>{d('fields.group')}</span>
              <input className="input" list="dam-field-groups" value={v.group ?? ''} maxLength={60} onChange={(e) => set({ group: e.target.value || null })} />
              <datalist id="dam-field-groups">{groups.map((g) => <option key={g} value={g} />)}</datalist>
              <small className="muted">{d('fields.groupHint')}</small>
            </label>
            <label className="field">
              <span>{d('fields.description')}</span>
              <input className="input" value={v.description ?? ''} maxLength={255} onChange={(e) => set({ description: e.target.value || null })} />
            </label>
            <label className="check">
              <input type="checkbox" checked={v.required} onChange={(e) => set({ required: e.target.checked })} />
              <span>{d('fields.required')} <small className="muted">— {d('fields.requiredHint')}</small></span>
            </label>
            {save.error && !errors && <p className="form-error" role="alert">{save.error.message}</p>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={save.isPending}>{d('fields.save')}</button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
