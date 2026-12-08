import { useEffect, useMemo, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { ErrorState } from '../components/States';
import { Confirm, Glyph } from '../access/ui';
import { useCreateLayout, useCustomLayout, useCustomLayouts, useDeleteLayout, useSaveLayout } from './api';
import { classFields, shownNames } from './layouts';
import { LayoutBuilder } from './LayoutBuilder';
import { useClassText } from './text';
import { toDefTree, toEditTree } from './tree';
import type { CustomLayoutDoc, DefNode, EditNode, TypeInfo } from './types';

interface Draft {
  name: string;
  description: string;
  default: boolean;
  tree: EditNode;
}

const draftOf = (l: CustomLayoutDoc): Draft => ({ name: l.name, description: l.description, default: l.default, tree: toEditTree(l.layoutDefinitions, false) });
const snap = (d: Draft) => JSON.stringify({ ...d, tree: toDefTree(d.tree) });

/** Custom layouts of a class: other arrangements of its saved fields, for users and roles. */
export function CustomLayoutsPane({ classId, master, classDirty, types, classes, toast, onDirty }: {
  classId: string;
  master: DefNode;
  classDirty: boolean;
  types: TypeInfo[];
  classes: { id: string; name: string }[];
  toast: { show: (message: string, error?: boolean) => void };
  onDirty: (dirty: boolean) => void;
}) {
  const { c } = useClassText();
  const list = useCustomLayouts(classId);
  const [selected, setSelected] = useState<string | null>(null);
  const loaded = useCustomLayout(classId, selected);
  const save = useSaveLayout(classId);
  const remove = useDeleteLayout(classId);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [snapshot, setSnapshot] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [creating, setCreating] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [switchTo, setSwitchTo] = useState<string | null>(null);
  const arrange = useMemo(() => ({ master, fields: classFields(master) }), [master]);

  // open the default layout, else the first one
  useEffect(() => {
    if (!selected && list.data?.length) setSelected((list.data.find((l) => l.default) ?? list.data[0]).id);
  }, [list.data, selected]);

  useEffect(() => {
    if (loaded.data && loaded.data.id === selected) {
      const d = draftOf(loaded.data);
      setDraft(d);
      setSnapshot(snap(d));
      setErrors({});
    }
  }, [loaded.data, selected]);

  const dirty = !!draft && snap(draft) !== snapshot;
  useEffect(() => onDirty(dirty), [dirty, onDirty]);

  const open = (id: string) => {
    if (id === selected) return;
    if (dirty) setSwitchTo(id);
    else { setDraft(null); setSelected(id); }
  };

  const failed = (e: unknown) => {
    const body = e instanceof ApiError ? (e.body as { errors?: Record<string, string> } | undefined) : undefined;
    if (body?.errors) setErrors(body.errors);
    toast.show(body?.errors?._ ?? (e as Error).message, true);
  };

  const store = () => {
    if (!draft || !loaded.data) return;
    save.mutate({
      id: loaded.data.id, name: draft.name, description: draft.description, default: draft.default,
      modificationDate: loaded.data.modificationDate, layoutDefinitions: toDefTree(draft.tree),
    }, {
      onSuccess: (l) => {
        const d = draftOf(l);
        setDraft(d);
        setSnapshot(snap(d));
        setErrors({});
        toast.show(c('layouts.saved', { name: l.name }));
      },
      onError: failed,
    });
  };

  if (list.isError) return <ErrorState message={list.error.message} onRetry={() => list.refetch()} />;
  const layouts = list.data ?? [];
  const current = layouts.find((l) => l.id === selected);
  const writable = current?.writable ?? false;
  const fieldCount = arrange.fields.size;

  return (
    <div className="stack ce-layouts">
      <p className="muted">{c('layouts.hint')}</p>
      {classDirty && <p className="notice ce-warn">{c('layouts.unsavedClass')}</p>}

      <div className="ce-layout-bar">
        <div className="ce-layout-list" role="tablist" aria-label={c('tab.layouts')}>
          {layouts.map((l) => (
            <button key={l.id} type="button" role="tab" aria-selected={l.id === selected} className={`ce-layout-chip${l.id === selected ? ' is-on' : ''}`} onClick={() => open(l.id)}>
              {l.name}
              {l.default && <span className="tag tag-xs">{c('layouts.defaultTag')}</span>}
            </button>
          ))}
          {list.isSuccess && layouts.length === 0 && <span className="muted">{c('layouts.empty')}</span>}
        </div>
        <button type="button" className="btn btn-sm" onClick={() => setCreating(true)}><Glyph name="plus" size={14} /> {c('layouts.new')}</button>
      </div>

      {selected && !draft && <p className="state">{c('common.loading')}</p>}
      {draft && current && (
        <>
          <div className="ce-layout-head">
            <label className="field">
              <span>{c('layouts.name')}</span>
              <input className="input" value={draft.name} disabled={!writable} aria-invalid={!!errors.name} onChange={(e) => setDraft({ ...draft, name: e.target.value })} />
              {errors.name && <span className="form-error">{errors.name}</span>}
            </label>
            <label className="field grow">
              <span>{c('layouts.description')}</span>
              <input className="input" value={draft.description} disabled={!writable} onChange={(e) => setDraft({ ...draft, description: e.target.value })} />
            </label>
            <label className="check" title={c('layouts.defaultHint')}>
              <input type="checkbox" checked={draft.default} disabled={!writable} onChange={(e) => setDraft({ ...draft, default: e.target.checked })} />
              {c('layouts.default')}
            </label>
            <span className="muted small ce-layout-count">{c('layouts.count', { n: shownNames(draft.tree).size, total: fieldCount })}</span>
            <div className="head-actions">
              {dirty && <span className="ce-dirty">{c('editor.unsaved')}</span>}
              {dirty && <button type="button" className="btn" onClick={() => { if (loaded.data) { const d = draftOf(loaded.data); setDraft(d); setErrors({}); } }}>{c('editor.discard')}</button>}
              <button type="button" className="icon-btn icon-danger" aria-label={c('layouts.delete')} title={c('layouts.delete')} disabled={!writable} onClick={() => setDeleting(true)}>
                <Glyph name="bin" />
              </button>
              <button type="button" className="btn btn-primary" disabled={!writable || !dirty || save.isPending} onClick={store}>
                {save.isPending ? c('editor.saving') : c('layouts.save')}
              </button>
            </div>
          </div>
          {!writable && <p className="notice">{c('layouts.readonly')}</p>}
          {Object.keys(errors).length > 0 && <p className="banner banner-error" role="alert">{errors._ ?? c('editor.errors')}</p>}
          <LayoutBuilder key={current.id} root={draft.tree} types={types} classes={classes} errors={errors} disabled={!writable} arrange={arrange}
            onChange={(tree) => setDraft({ ...draft, tree })} />
        </>
      )}

      {creating && (
        <CreateLayoutDialog classId={classId} layouts={layouts.map((l) => ({ id: l.id, name: l.name }))} onClose={() => setCreating(false)}
          onCreated={(id, name) => { setCreating(false); setDraft(null); setSelected(id); toast.show(c('layouts.created', { name })); }} />
      )}
      <Confirm open={deleting} danger title={c('layouts.deleteTitle', { name: current?.name ?? '' })} action={c('layouts.delete')} busy={remove.isPending}
        body={c('layouts.deleteBody')} onClose={() => setDeleting(false)}
        onConfirm={() => current && remove.mutate(current.id, {
          onSuccess: () => { setDeleting(false); setDraft(null); setSelected(null); toast.show(c('layouts.deleted', { name: current.name })); },
          onError: (e) => { setDeleting(false); failed(e); },
        })} />
      <Confirm open={!!switchTo} title={c('layouts.switchTitle')} action={c('editor.discard')} body={c('layouts.switchBody', { name: current?.name ?? '' })}
        onClose={() => setSwitchTo(null)} onConfirm={() => { setDraft(null); setSelected(switchTo); setSwitchTo(null); }} />
    </div>
  );
}

function CreateLayoutDialog({ classId, layouts, onClose, onCreated }: {
  classId: string;
  layouts: { id: string; name: string }[];
  onClose: () => void;
  onCreated: (id: string, name: string) => void;
}) {
  const { c } = useClassText();
  const create = useCreateLayout(classId);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [from, setFrom] = useState('0');
  const errors = create.error instanceof ApiError ? ((create.error.body as { errors?: Record<string, string> } | undefined)?.errors ?? {}) : {};
  const submit = () => create.mutate({ name, description, from }, { onSuccess: (l) => onCreated(l.id, l.name) });

  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{c('layouts.newTitle')}</Dialog.Title>
          <form className="stack" onSubmit={(e) => { e.preventDefault(); submit(); }}>
            <label className="field">
              <span>{c('layouts.name')}</span>
              <input className="input" autoFocus value={name} aria-invalid={!!errors.name} onChange={(e) => setName(e.target.value)} />
              {errors.name && <span className="form-error">{errors.name}</span>}
              {errors.id && <span className="form-error">{errors.id}</span>}
            </label>
            <label className="field">
              <span>{c('layouts.description')}</span>
              <input className="input" value={description} onChange={(e) => setDescription(e.target.value)} />
            </label>
            <label className="field">
              <span>{c('layouts.copyFrom')}</span>
              <select className="input" value={from} onChange={(e) => setFrom(e.target.value)}>
                <option value="0">{c('layouts.main')}</option>
                {layouts.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
              </select>
            </label>
            {create.error && !Object.keys(errors).length && <p className="form-error" role="alert">{create.error.message}</p>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={!name.trim() || create.isPending}>{c('layouts.create')}</button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
