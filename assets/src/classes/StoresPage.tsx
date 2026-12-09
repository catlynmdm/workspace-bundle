import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { useSearchParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { useQuery } from '@tanstack/react-query';
import { ErrorState } from '../components/States';
import { Icon } from '../layout/icons';
import { Confirm, Glyph, Tabs, fieldErrors, useToast } from '../access/ui';
import { useEditorTypes } from './api';
import { DefinitionNav, DeleteDialog } from './DefinitionPages';
import { NodeSettings } from './NodeSettings';
import {
  fetchAllKeys, useCollection, useCollections, useGroup, useGroups, useKey, useKeys, useStores, useStoreWrite,
  type GroupDoc, type KeyDoc, type StoreSummary,
} from './stores';
import { useClassText } from './text';
import { toDefTree, toEditTree } from './tree';
import type { EditNode, TypeInfo } from './types';
import './classes.css';

type Tab = 'keys' | 'groups' | 'collections';
type Toast = ReturnType<typeof useToast>;

export function StoresPage() {
  const { c } = useClassText();
  const stores = useStores();
  const [params, setParams] = useSearchParams();
  const [dialog, setDialog] = useState<null | 'new' | 'edit' | 'delete'>(null);
  const write = useStoreWrite();
  const toast = useToast();
  const list = stores.data ?? [];
  const storeId = Number(params.get('store')) || list[0]?.id || 0;
  const store = list.find((s) => s.id === storeId);
  const tab = (['keys', 'groups', 'collections'].includes(params.get('tab') ?? '') ? params.get('tab') : 'keys') as Tab;
  const set = (patch: Record<string, string>) => setParams((p) => { Object.entries(patch).forEach(([k, v]) => p.set(k, v)); return p; }, { replace: true });

  return (
    <div className="page ce-page">
      <div className="page-head">
        <div>
          <h1>{c('stores.title')}</h1>
          <p className="muted">{c('stores.subtitle')}</p>
        </div>
        <div className="head-actions">
          {list.length > 0 && (
            <label className="inline">
              <span className="muted">{c('stores.store')}</span>
              <select className="input" value={storeId} onChange={(e) => set({ store: e.target.value })}>
                {list.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
              </select>
            </label>
          )}
          {store && <button type="button" className="btn" onClick={() => setDialog('edit')}><Glyph name="pencil" /> {c('stores.edit')}</button>}
          {store && <button type="button" className="icon-btn icon-danger" aria-label={c('defs.delete', { name: store.name })} title={c('defs.delete', { name: store.name })} onClick={() => { write.reset(); setDialog('delete'); }}><Glyph name="bin" /></button>}
          <button type="button" className="btn btn-primary" onClick={() => setDialog('new')}><Glyph name="plus" /> {c('stores.new')}</button>
        </div>
      </div>
      <DefinitionNav />
      {stores.isError && <ErrorState message={stores.error.message} onRetry={() => stores.refetch()} />}
      {stores.isLoading && <p className="state">{c('common.loading')}</p>}
      {stores.data && !store && <div className="panel ce-panel"><p className="state">{c('stores.none')}</p></div>}
      {store && (
        <div className="panel ce-panel">
          <Tabs label={store.name} value={tab} onChange={(t) => set({ tab: t })} tabs={[
            { id: 'keys', label: c('stores.keys'), count: store.keys },
            { id: 'groups', label: c('stores.groups'), count: store.groups },
            { id: 'collections', label: c('stores.collections'), count: store.collections },
          ]} />
          {tab === 'keys' && <KeysPane key={store.id} store={store.id} toast={toast} />}
          {tab === 'groups' && <GroupsPane key={store.id} store={store.id} toast={toast} />}
          {tab === 'collections' && <CollectionsPane key={store.id} store={store.id} toast={toast} />}
        </div>
      )}
      {dialog === 'delete' && store && (
        <DeleteDialog name={store.name} busy={write.isPending} error={write.error ? fieldErrors(write.error)._ ?? write.error.message : undefined}
          body={c('stores.deleteBody', { name: store.name, keys: store.keys, groups: store.groups, collections: store.collections })} confirmLabel={c('stores.deleteConfirm')}
          onClose={() => setDialog(null)}
          onConfirm={(typed) => write.mutate({ path: `/${store.id}`, method: 'DELETE', body: { confirm: typed } }, {
            onSuccess: () => { setDialog(null); toast.show(c('stores.deleted', { name: store.name })); setParams((p) => { p.delete('store'); return p; }, { replace: true }); },
          })} />
      )}
      {(dialog === 'new' || dialog === 'edit') && <StoreDialog store={dialog === 'edit' ? store : undefined} onClose={() => setDialog(null)} onSaved={(id) => { setDialog(null); set({ store: String(id) }); }} />}
      {toast.node}
    </div>
  );
}

function StoreDialog({ store, onClose, onSaved }: { store?: StoreSummary; onClose: () => void; onSaved: (id: number) => void }) {
  const { c } = useClassText();
  const write = useStoreWrite();
  const [name, setName] = useState(store?.name ?? '');
  const [description, setDescription] = useState(store?.description ?? '');
  const errors = fieldErrors(write.error);
  const submit = (e: FormEvent) => {
    e.preventDefault();
    write.mutate({ path: store ? `/${store.id}` : '', method: store ? 'PUT' : 'POST', body: { name, description } }, {
      onSuccess: (r) => onSaved((r.store as { id: number }).id),
    });
  };
  return (
    <NameDialog title={store ? c('stores.edit') : c('stores.new')} name={name} description={description} error={errors.name ?? (write.isError && !errors.name ? write.error.message : undefined)}
      busy={write.isPending} onName={setName} onDescription={setDescription} onSubmit={submit} onClose={onClose} />
  );
}

function NameDialog({ title, name, description, error, busy, extra, onName, onDescription, onSubmit, onClose }: {
  title: string;
  name: string;
  description?: string;
  error?: string;
  busy: boolean;
  extra?: ReactNode;
  onName: (v: string) => void;
  onDescription?: (v: string) => void;
  onSubmit: (e: FormEvent) => void;
  onClose: () => void;
}) {
  const { c } = useClassText();
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <form className="stack" onSubmit={onSubmit}>
            <Dialog.Title className="dialog-title">{title}</Dialog.Title>
            <label className="field">
              <span>{c('stores.name')}</span>
              <input className="input" required autoFocus value={name} aria-invalid={!!error} onChange={(e) => onName(e.target.value)} />
              {error && <span className="form-error">{error}</span>}
            </label>
            {extra}
            {onDescription && (
              <label className="field">
                <span>{c('stores.description')}</span>
                <textarea className="input" rows={2} value={description} onChange={(e) => onDescription(e.target.value)} />
              </label>
            )}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{c('defs.save')}</button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

function KeysPane({ store, toast }: { store: number; toast: Toast }) {
  const { c, typeName } = useClassText();
  const [q, setQ] = useState('');
  const [disabled, setDisabled] = useState(false);
  const [selected, setSelected] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);
  const keys = useKeys(store, q, disabled);
  const rows = keys.data?.pages.flatMap((p) => p.keys) ?? [];
  const total = keys.data?.pages[0]?.total ?? 0;
  return (
    <div className="cs-split">
      <div className="cs-list">
        <div className="toolbar">
          <div className="searchbox">
            <span className="searchbox-icon"><Icon name="search" size={16} /></span>
            <input className="input" type="search" placeholder={c('stores.searchKeys')} aria-label={c('stores.searchKeys')} value={q} onChange={(e) => setQ(e.target.value)} />
          </div>
          <label className="inline small"><input type="checkbox" checked={disabled} onChange={(e) => setDisabled(e.target.checked)} /> {c('stores.showDisabled')}</label>
          <button type="button" className="btn btn-sm" onClick={() => setCreating(true)}><Glyph name="plus" /> {c('stores.newKey')}</button>
        </div>
        {keys.isError ? <ErrorState message={keys.error.message} onRetry={() => keys.refetch()} /> : (
          <table className="ce-table">
            <thead>
              <tr>
                <th scope="col">{c('stores.name')}</th>
                <th scope="col">{c('list.col.title')}</th>
                <th scope="col">{c('stores.type')}</th>
                <th scope="col" className="num">{c('stores.groups')}</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((k) => (
                <tr key={k.id} className={k.id === selected ? 'is-selected' : undefined}>
                  <td>
                    <button type="button" className="btn-link mono" aria-current={k.id === selected ? 'true' : undefined} onClick={() => setSelected(k.id)}>{k.name}</button>
                    {!k.enabled && <span className="tag tag-xs">{c('stores.disabled')}</span>}
                  </td>
                  <td>{k.title}</td>
                  <td className="muted">{typeName(k.type)}</td>
                  <td className="num">{k.groups}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        {keys.data && rows.length === 0 && <p className="state">{c('stores.noKeys')}</p>}
        {keys.hasNextPage && (
          <button type="button" className="btn btn-sm cs-more" disabled={keys.isFetchingNextPage} onClick={() => keys.fetchNextPage()}>
            {c('stores.more', { shown: rows.length, total })}
          </button>
        )}
      </div>
      <div className="cs-detail">
        {selected === null ? <p className="state">{c('stores.pickKey')}</p> : <KeyEditor key={selected} store={store} id={selected} toast={toast} onDeleted={() => setSelected(null)} />}
      </div>
      {creating && <NewKeyDialog store={store} onClose={() => setCreating(false)} onCreated={(id) => { setCreating(false); setSelected(id); }} />}
    </div>
  );
}

function useStoreTypes(): TypeInfo[] {
  const types = useEditorTypes();
  return useMemo(() => (types.data?.types ?? []).filter((t) => t.kind === 'data' && t.allowIn.includes('classificationstore')), [types.data]);
}

function NewKeyDialog({ store, onClose, onCreated }: { store: number; onClose: () => void; onCreated: (id: number) => void }) {
  const { c, typeName } = useClassText();
  const write = useStoreWrite();
  const types = useStoreTypes();
  const [name, setName] = useState('');
  const [type, setType] = useState('input');
  const errors = fieldErrors(write.error);
  return (
    <NameDialog title={c('stores.newKey')} name={name} error={errors.name ?? errors.type ?? (write.isError && !errors.name && !errors.type ? write.error.message : undefined)} busy={write.isPending}
      onName={setName} onClose={onClose}
      onSubmit={(e) => { e.preventDefault(); write.mutate({ path: `/${store}/keys`, method: 'POST', body: { name: name.trim(), type } }, { onSuccess: (r) => onCreated((r.key as KeyDoc).id) }); }}
      extra={(
        <label className="field">
          <span>{c('stores.type')}</span>
          <select className="input" value={type} onChange={(e) => setType(e.target.value)}>
            {types.map((t) => <option key={t.type} value={t.type}>{typeName(t.type)}</option>)}
          </select>
        </label>
      )} />
  );
}

function KeyEditor({ store, id, toast, onDeleted }: { store: number; id: number; toast: Toast; onDeleted: () => void }) {
  const { c, typeName } = useClassText();
  const key = useKey(store, id);
  const types = useStoreTypes();
  const editorTypes = useEditorTypes();
  const write = useStoreWrite();
  const [node, setNode] = useState<EditNode | null>(null);
  const [description, setDescription] = useState('');
  const [enabled, setEnabled] = useState(true);
  const [deleting, setDeleting] = useState(false);
  const remove = useStoreWrite();
  useEffect(() => {
    if (!key.data) return;
    setNode(toEditTree(key.data.definition));
    setDescription(key.data.description);
    setEnabled(key.data.enabled);
  }, [key.data]);
  if (key.isError) return <ErrorState message={key.error.message} onRetry={() => key.refetch()} />;
  if (!key.data || !node) return <p className="state">{c('common.loading')}</p>;
  const errors = fieldErrors(write.error);
  const type = types.find((t) => t.type === node.fieldtype);
  const changeType = (next: string) => {
    const info = types.find((t) => t.type === next);
    setNode({ ...(info?.defaults ?? {}), datatype: 'data', fieldtype: next, name: node.name, title: node.title, _id: node._id } as EditNode);
  };
  const save = () => write.mutate({ path: `/${store}/keys/${id}`, method: 'PUT', body: { description, enabled, definition: toDefTree(node) } }, {
    onSuccess: () => toast.show(c('defs.saved', { name: key.data.name })),
    onError: (e) => toast.show(e.message, true),
  });
  return (
    <section className="stack" aria-label={key.data.name}>
      <div className="inline">
        <h2 className="ce-h grow mono">{key.data.name}</h2>
        <button type="button" className="btn btn-primary btn-sm" disabled={write.isPending} onClick={save}>{c('defs.save')}</button>
        <button type="button" className="icon-btn icon-danger" aria-label={c('defs.delete', { name: key.data.name })} title={c('defs.delete', { name: key.data.name })} onClick={() => { remove.reset(); setDeleting(true); }}><Glyph name="bin" /></button>
      </div>
      {Object.keys(errors).length > 0 && <p className="banner banner-error" role="alert">{errors._ ?? c('editor.errors')}</p>}
      {deleting && (
        <DeleteDialog name={key.data.name} busy={remove.isPending} error={remove.error?.message}
          body={c('stores.deleteKeyBody', { name: key.data.name, groups: key.data.groups.length, values: key.data.values })}
          onClose={() => setDeleting(false)}
          onConfirm={(typed) => remove.mutate({ path: `/${store}/keys/${id}`, method: 'DELETE', body: { confirm: typed } }, {
            onSuccess: () => { setDeleting(false); toast.show(c('stores.deleted', { name: key.data.name })); onDeleted(); },
          })} />
      )}
      <label className="inline small"><input type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} /> {c('stores.enabled')}</label>
      <p className="muted small">{c('stores.disableHint')}</p>
      <label className="field">
        <span>{c('stores.description')}</span>
        <textarea className="input" rows={2} value={description} onChange={(e) => setDescription(e.target.value)} />
      </label>
      <label className="field">
        <span>{c('stores.type')}</span>
        <select className="input" value={node.fieldtype} onChange={(e) => changeType(e.target.value)}>
          {types.map((t) => <option key={t.type} value={t.type}>{typeName(t.type)}</option>)}
        </select>
        {errors['definition.fieldtype'] && <span className="form-error">{errors['definition.fieldtype']}</span>}
      </label>
      <NodeSettings node={node} type={type} classes={editorTypes.data?.classes ?? []} errors={errors} path="definition" disabled={false} fixedName
        onChange={(patch) => setNode({ ...node, ...patch })} />
      {key.data.groups.length > 0 && (
        <p className="small">{c('stores.inGroups')} {key.data.groups.map((g) => <span key={g.id} className="tag tag-xs">{g.name}</span>)}</p>
      )}
    </section>
  );
}

/** A list of named items with order and removal, plus a picker for more. */
function OrderedList<T extends { id: number; name: string }>({ items, options, label, addLabel, render, onChange }: {
  items: T[];
  options: { id: number; name: string }[];
  label: string;
  addLabel: string;
  render?: (item: T, i: number) => ReactNode;
  onChange: (items: T[], added?: { id: number; name: string }) => void;
}) {
  const { c } = useClassText();
  const free = options.filter((o) => !items.some((i) => i.id === o.id));
  const swap = (i: number, j: number) => {
    const next = [...items];
    [next[i], next[j]] = [next[j], next[i]];
    onChange(next);
  };
  return (
    <div className="stack">
      <ol className="cs-ordered" aria-label={label}>
        {items.map((item, i) => (
          <li key={item.id}>
            <span className="grow">{item.name}</span>
            {render?.(item, i)}
            <button type="button" className="icon-btn" aria-label={c('stores.up', { name: item.name })} disabled={i === 0} onClick={() => swap(i, i - 1)}>↑</button>
            <button type="button" className="icon-btn" aria-label={c('stores.down', { name: item.name })} disabled={i === items.length - 1} onClick={() => swap(i, i + 1)}>↓</button>
            <button type="button" className="icon-btn" aria-label={c('defs.removeTarget', { name: item.name })} onClick={() => onChange(items.filter((x) => x.id !== item.id))}>×</button>
          </li>
        ))}
      </ol>
      {free.length > 0 && (
        <select className="input" aria-label={addLabel} value="" onChange={(e) => {
          const o = free.find((x) => String(x.id) === e.target.value);
          if (o) onChange(items, o);
        }}>
          <option value="">{addLabel}…</option>
          {free.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
      )}
    </div>
  );
}

function GroupsPane({ store, toast }: { store: number; toast: Toast }) {
  const { c } = useClassText();
  const groups = useGroups(store);
  const [selected, setSelected] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);
  return (
    <Split
      list={(
        <NamedList rows={groups.data} error={groups.error?.message} selected={selected} count={(g) => g.keys} countLabel={c('stores.keys')}
          newLabel={c('stores.newGroup')} empty={c('stores.noGroups')} onNew={() => setCreating(true)} onPick={setSelected} />
      )}
      detail={selected === null ? <p className="state">{c('stores.pickGroup')}</p> : <GroupEditor key={selected} store={store} id={selected} toast={toast} onDeleted={() => setSelected(null)} />}
      dialog={creating && <CreateNamed store={store} kind="groups" title={c('stores.newGroup')} onClose={() => setCreating(false)} onCreated={(id) => { setCreating(false); setSelected(id); }} />}
    />
  );
}

function GroupEditor({ store, id, toast, onDeleted }: { store: number; id: number; toast: Toast; onDeleted: () => void }) {
  const { c } = useClassText();
  const group = useGroup(store, id);
  const allKeys = useQuery({ queryKey: ['class-editor', 'stores', store, 'all-keys'], queryFn: () => fetchAllKeys(store) });
  const write = useStoreWrite();
  const [draft, setDraft] = useState<GroupDoc | null>(null);
  const [deleting, setDeleting] = useState(false);
  useEffect(() => { if (group.data) setDraft(group.data); }, [group.data]);
  if (group.isError) return <ErrorState message={group.error.message} onRetry={() => group.refetch()} />;
  if (!draft) return <p className="state">{c('common.loading')}</p>;
  const errors = fieldErrors(write.error);
  const save = () => write.mutate({ path: `/${store}/groups/${id}`, method: 'PUT', body: { name: draft.name, description: draft.description, keys: draft.keys.map((k) => ({ id: k.id, mandatory: k.mandatory })) } }, {
    onSuccess: () => toast.show(c('defs.saved', { name: draft.name })),
    onError: (e) => toast.show(e.message, true),
  });
  return (
    <section className="stack" aria-label={draft.name}>
      <EditorHead name={draft.name} busy={write.isPending} onSave={save} onDelete={() => setDeleting(true)} />
      <NameFields name={draft.name} description={draft.description} error={errors.name} onChange={(patch) => setDraft({ ...draft, ...patch })} />
      <h3 className="ce-h">{c('stores.keys')}</h3>
      {errors.keys && <span className="form-error">{errors.keys}</span>}
      <OrderedList items={draft.keys} label={c('stores.keys')} addLabel={c('stores.addKey')}
        options={(allKeys.data ?? []).map((k) => ({ id: k.id, name: k.name }))}
        render={(k, i) => (
          <label className="inline small">
            <input type="checkbox" checked={k.mandatory} onChange={(e) => setDraft({ ...draft, keys: draft.keys.map((x, j) => (j === i ? { ...x, mandatory: e.target.checked } : x)) })} />
            {c('stores.mandatory')}
          </label>
        )}
        onChange={(keys, added) => {
          const full = allKeys.data?.find((k) => k.id === added?.id);
          setDraft({ ...draft, keys: added && full ? [...keys, { id: full.id, name: full.name, title: full.title, type: full.type, mandatory: false }] : keys });
        }} />
      <Confirm open={deleting} title={c('stores.deleteGroup')} body={c('stores.deleteGroupBody', { name: draft.name })} action={c('stores.deleteGroup')} danger busy={write.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={() => write.mutate({ path: `/${store}/groups/${id}`, method: 'DELETE' }, { onSuccess: () => { setDeleting(false); onDeleted(); } })} />
    </section>
  );
}

function CollectionsPane({ store, toast }: { store: number; toast: Toast }) {
  const { c } = useClassText();
  const collections = useCollections(store);
  const [selected, setSelected] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);
  return (
    <Split
      list={(
        <NamedList rows={collections.data} error={collections.error?.message} selected={selected} count={(x) => x.groups} countLabel={c('stores.groups')}
          newLabel={c('stores.newCollection')} empty={c('stores.noCollections')} onNew={() => setCreating(true)} onPick={setSelected} />
      )}
      detail={selected === null ? <p className="state">{c('stores.pickCollection')}</p> : <CollectionEditor key={selected} store={store} id={selected} toast={toast} onDeleted={() => setSelected(null)} />}
      dialog={creating && <CreateNamed store={store} kind="collections" title={c('stores.newCollection')} onClose={() => setCreating(false)} onCreated={(id) => { setCreating(false); setSelected(id); }} />}
    />
  );
}

function CollectionEditor({ store, id, toast, onDeleted }: { store: number; id: number; toast: Toast; onDeleted: () => void }) {
  const { c } = useClassText();
  const collection = useCollection(store, id);
  const groups = useGroups(store);
  const write = useStoreWrite();
  const [draft, setDraft] = useState<{ name: string; description: string; groups: { id: number; name: string }[] } | null>(null);
  const [deleting, setDeleting] = useState(false);
  useEffect(() => { if (collection.data) setDraft(collection.data); }, [collection.data]);
  if (collection.isError) return <ErrorState message={collection.error.message} onRetry={() => collection.refetch()} />;
  if (!draft) return <p className="state">{c('common.loading')}</p>;
  const errors = fieldErrors(write.error);
  const save = () => write.mutate({ path: `/${store}/collections/${id}`, method: 'PUT', body: { name: draft.name, description: draft.description, groups: draft.groups.map((g) => g.id) } }, {
    onSuccess: () => toast.show(c('defs.saved', { name: draft.name })),
    onError: (e) => toast.show(e.message, true),
  });
  return (
    <section className="stack" aria-label={draft.name}>
      <EditorHead name={draft.name} busy={write.isPending} onSave={save} onDelete={() => setDeleting(true)} />
      <NameFields name={draft.name} description={draft.description} error={errors.name} onChange={(patch) => setDraft({ ...draft, ...patch })} />
      <h3 className="ce-h">{c('stores.groups')}</h3>
      <OrderedList items={draft.groups} label={c('stores.groups')} addLabel={c('stores.addGroup')} options={groups.data ?? []}
        onChange={(items, added) => setDraft({ ...draft, groups: added ? [...items, added] : items })} />
      <Confirm open={deleting} title={c('stores.deleteCollection')} body={c('stores.deleteCollectionBody', { name: draft.name })} action={c('stores.deleteCollection')} danger busy={write.isPending}
        onClose={() => setDeleting(false)}
        onConfirm={() => write.mutate({ path: `/${store}/collections/${id}`, method: 'DELETE' }, { onSuccess: () => { setDeleting(false); onDeleted(); } })} />
    </section>
  );
}

function Split({ list, detail, dialog }: { list: ReactNode; detail: ReactNode; dialog?: ReactNode }) {
  return (
    <div className="cs-split">
      <div className="cs-list">{list}</div>
      <div className="cs-detail">{detail}</div>
      {dialog}
    </div>
  );
}

function NamedList<T extends { id: number; name: string; description: string }>({ rows, error, selected, count, countLabel, newLabel, empty, onNew, onPick }: {
  rows?: T[];
  error?: string;
  selected: number | null;
  count: (row: T) => number;
  countLabel: string;
  newLabel: string;
  empty: string;
  onNew: () => void;
  onPick: (id: number) => void;
}) {
  const { c } = useClassText();
  if (error) return <ErrorState message={error} />;
  return (
    <>
      <div className="toolbar">
        <span className="grow" />
        <button type="button" className="btn btn-sm" onClick={onNew}><Glyph name="plus" /> {newLabel}</button>
      </div>
      {!rows ? <p className="state">{c('common.loading')}</p> : rows.length === 0 ? <p className="state">{empty}</p> : (
        <table className="ce-table">
          <thead>
            <tr>
              <th scope="col">{c('stores.name')}</th>
              <th scope="col">{c('stores.description')}</th>
              <th scope="col" className="num">{countLabel}</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id} className={r.id === selected ? 'is-selected' : undefined}>
                <td><button type="button" className="btn-link" aria-current={r.id === selected ? 'true' : undefined} onClick={() => onPick(r.id)}>{r.name}</button></td>
                <td className="muted">{r.description}</td>
                <td className="num">{count(r)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </>
  );
}

function CreateNamed({ store, kind, title, onClose, onCreated }: { store: number; kind: 'groups' | 'collections'; title: string; onClose: () => void; onCreated: (id: number) => void }) {
  const write = useStoreWrite();
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const errors = fieldErrors(write.error);
  return (
    <NameDialog title={title} name={name} description={description} error={errors.name ?? (write.isError && !errors.name ? write.error.message : undefined)} busy={write.isPending}
      onName={setName} onDescription={setDescription} onClose={onClose}
      onSubmit={(e) => {
        e.preventDefault();
        write.mutate({ path: `/${store}/${kind}`, method: 'POST', body: { name, description } }, {
          onSuccess: (r) => onCreated(((r.group ?? r.collection) as { id: number }).id),
        });
      }} />
  );
}

function EditorHead({ name, busy, onSave, onDelete }: { name: string; busy: boolean; onSave: () => void; onDelete: () => void }) {
  const { c } = useClassText();
  return (
    <div className="inline">
      <h2 className="ce-h grow">{name}</h2>
      <button type="button" className="icon-btn icon-danger" aria-label={c('defs.delete', { name })} title={c('defs.delete', { name })} onClick={onDelete}><Glyph name="bin" /></button>
      <button type="button" className="btn btn-primary btn-sm" disabled={busy} onClick={onSave}>{c('defs.save')}</button>
    </div>
  );
}

function NameFields({ name, description, error, onChange }: { name: string; description: string; error?: string; onChange: (patch: { name?: string; description?: string }) => void }) {
  const { c } = useClassText();
  return (
    <>
      <label className="field">
        <span>{c('stores.name')}</span>
        <input className="input" value={name} aria-invalid={!!error} onChange={(e) => onChange({ name: e.target.value })} />
        {error && <span className="form-error">{error}</span>}
      </label>
      <label className="field">
        <span>{c('stores.description')}</span>
        <textarea className="input" rows={2} value={description} onChange={(e) => onChange({ description: e.target.value })} />
      </label>
    </>
  );
}
