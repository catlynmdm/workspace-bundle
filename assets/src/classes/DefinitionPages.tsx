import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Link, NavLink, useNavigate, useParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { bootstrap } from '../bootstrap';
import { ErrorState } from '../components/States';
import { Icon } from '../layout/icons';
import { useI18n } from '../i18n';
import { Glyph, fieldErrors, useToast } from '../access/ui';
import { readExportFile, useEditorTypes } from './api';
import {
  CONTEXT, defExportUrl, removedFields, useCreateDefinition, useDefinition, useDefinitions, useDeleteDefinition, useSaveDefinition,
  type BrickTarget, type DefDocument, type DefKind,
} from './defs';
import { LayoutBuilder } from './LayoutBuilder';
import { useClassText, type ClassKey } from './text';
import { countFields, toDefTree, toEditTree } from './tree';
import type { EditNode } from './types';
import './classes.css';

const SECTIONS: [string, ClassKey, string][] = [
  ['/class-editor', 'defs.classes', 'classes'],
  ['/class-editor/fieldcollections', 'defs.fieldcollections', 'fieldcollections'],
  ['/class-editor/objectbricks', 'defs.objectbricks', 'objectbricks'],
  ['/class-editor/stores', 'defs.stores', 'classificationstore'],
  ['/class-editor/selectoptions', 'defs.selectoptions', 'selectoptions'],
];

/** Whether the signed-in user may open a section of the class editor, by its permission. */
export const mayEdit = (permission: string) => bootstrap.user.admin || !!bootstrap.user.permissions[permission];

/** The first section the user may open, for someone without the classes permission. */
export const firstSection = () => SECTIONS.find(([, , p]) => mayEdit(p))?.[0] ?? null;

/** Classes, field collections and object bricks, each with its own list. */
export function DefinitionNav() {
  const { c } = useClassText();
  const can = bootstrap.user.admin ? null : bootstrap.user.permissions;
  const items = SECTIONS;
  return (
    <nav className="ce-defnav" aria-label={c('defs.nav')}>
      {items.filter(([, , p]) => !can || can[p]).map(([to, label]) => (
        <NavLink key={to} to={to} end className={({ isActive }) => (isActive ? 'is-on' : undefined)}>{c(label)}</NavLink>
      ))}
    </nav>
  );
}

export function DefinitionListPage({ kind }: { kind: DefKind }) {
  const { c } = useClassText();
  const { number } = useI18n();
  const list = useDefinitions(kind);
  const [q, setQ] = useState('');
  const [creating, setCreating] = useState(false);
  const rows = list.data?.definitions ?? [];
  const visible = rows.filter((x) => !q || `${x.key} ${x.title} ${x.group}`.toLowerCase().includes(q.toLowerCase()));

  return (
    <div className="page ce-page">
      <div className="page-head">
        <div>
          <h1>{c(`defs.${kind}`)}</h1>
          <p className="muted">{list.data ? c(`defs.${kind}.subtitle`, { n: rows.length }) : ' '}</p>
        </div>
        <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}><Glyph name="plus" /> {c(`defs.${kind}.one`)}</button>
      </div>
      <DefinitionNav />
      <div className="panel ce-panel">
        <div className="toolbar">
          <div className="searchbox">
            <span className="searchbox-icon"><Icon name="search" size={16} /></span>
            <input className="input" type="search" placeholder={c('defs.search')} aria-label={c('defs.search')} value={q} onChange={(e) => setQ(e.target.value)} />
          </div>
        </div>
        {list.isError ? <ErrorState message={list.error.message} onRetry={() => list.refetch()} /> : (
          <div className="table-scroll">
            <table className="ce-table">
              <thead>
                <tr>
                  <th scope="col">{c('defs.col.key')}</th>
                  <th scope="col">{c('list.col.title')}</th>
                  <th scope="col">{c('list.col.group')}</th>
                  <th scope="col" className="num">{c('list.col.fields')}</th>
                  <th scope="col">{c('defs.col.usage')}</th>
                </tr>
              </thead>
              <tbody>
                {visible.map((x) => (
                  <tr key={x.key}>
                    <td>
                      <Link to={`/class-editor/${kind}/${encodeURIComponent(x.key)}`} className="ce-classlink"><span className="mono">{x.key}</span></Link>
                      {!x.writable && <span className="tag tag-xs">{c('list.readonly')}</span>}
                    </td>
                    <td>{x.title}</td>
                    <td className="muted">{x.group}</td>
                    <td className="num">{number(x.fields)}</td>
                    <td>{x.usage.length ? x.usage.map((u) => <span key={`${u.class}.${u.field}`} className="tag tag-xs mono">{u.class}.{u.field}</span>) : <span className="muted">{c('defs.unused')}</span>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {list.isLoading && <p className="state">{c('common.loading')}</p>}
            {list.data && visible.length === 0 && <p className="state">{rows.length ? c('list.empty') : c('defs.empty')}</p>}
          </div>
        )}
      </div>
      {creating && <CreateDialog kind={kind} onClose={() => setCreating(false)} />}
    </div>
  );
}

function CreateDialog({ kind, onClose }: { kind: DefKind; onClose: () => void }) {
  const { c } = useClassText();
  const navigate = useNavigate();
  const create = useCreateDefinition(kind);
  const [key, setKey] = useState('');
  const [title, setTitle] = useState('');
  const [group, setGroup] = useState('');
  const [file, setFile] = useState<Record<string, unknown> | null>(null);
  const [fileError, setFileError] = useState(false);
  const errors = fieldErrors(create.error);
  const pickFile = async (f: File | undefined) => {
    setFileError(false);
    setFile(null);
    if (!f) return;
    const read = await readExportFile(f);
    if (!read) return setFileError(true);
    setFile(read.document);
    if (!key && read.name) setKey(read.name);
  };
  const submit = (e: FormEvent) => {
    e.preventDefault();
    create.mutate({ key: key.trim(), title: title.trim(), group: group.trim(), ...(file ? { document: file } : {}) }, {
      onSuccess: (r) => navigate(`/class-editor/${kind}/${encodeURIComponent(r.document.key)}`),
    });
  };
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <form className="stack" onSubmit={submit}>
            <Dialog.Title className="dialog-title">{c(`defs.${kind}.one`)}</Dialog.Title>
            <label className="field">
              <span>{c('defs.key')}</span>
              <input className="input mono" required autoFocus pattern="[A-Za-z][A-Za-z0-9_]*" value={key} onChange={(e) => setKey(e.target.value)} aria-invalid={!!errors.key} />
              <small className="muted">{c('defs.keyHint')}</small>
              {errors.key && <span className="form-error">{errors.key}</span>}
            </label>
            <label className="field">
              <span>{c('create.label')}</span>
              <input className="input" value={title} onChange={(e) => setTitle(e.target.value)} />
            </label>
            <label className="field">
              <span>{c('list.col.group')}</span>
              <input className="input" value={group} onChange={(e) => setGroup(e.target.value)} />
            </label>
            <label className="field">
              <span>{c('create.file')}</span>
              <input className="input" type="file" accept="application/json,.json" onChange={(e) => void pickFile(e.target.files?.[0])} aria-invalid={fileError} />
              {fileError && <span className="form-error">{c('editor.importFailed')}</span>}
            </label>
            {create.isError && !errors.key && <div className="form-error" role="alert">{create.error.message}</div>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={create.isPending || fileError}>{c('defs.createAction')}</button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

export function DefinitionEditorPage({ kind }: { kind: DefKind }) {
  const { key = '' } = useParams();
  const { c } = useClassText();
  const navigate = useNavigate();
  const loaded = useDefinition(kind, key);
  const types = useEditorTypes();
  const list = useDefinitions(kind);
  const save = useSaveDefinition(kind, key);
  const remove = useDeleteDefinition(kind);
  const toast = useToast();
  const fileInput = useRef<HTMLInputElement>(null);
  const [doc, setDoc] = useState<DefDocument | null>(null);
  const [tree, setTree] = useState<EditNode | null>(null);
  const [snapshot, setSnapshot] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [removing, setRemoving] = useState<string[] | null>(null);
  const [deleting, setDeleting] = useState(false);

  const reset = (base: DefDocument) => {
    const t = toEditTree(base.layoutDefinitions);
    setDoc(base);
    setTree(t);
    setSnapshot(JSON.stringify({ ...base, layoutDefinitions: toDefTree(t) }));
    setErrors({});
  };
  useEffect(() => {
    if (loaded.data && (!doc || doc.key !== loaded.data.document.key)) reset(loaded.data.document);
    // only on first load or another definition; saves reset explicitly
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [loaded.data]);

  const allowed = useMemo(() => (types.data?.types ?? []).filter((t) => t.allowIn.includes(CONTEXT[kind])), [types.data, kind]);
  const current = useMemo(() => (doc && tree ? { ...doc, layoutDefinitions: toDefTree(tree) } : null), [doc, tree]);
  const dirty = !!current && JSON.stringify(current) !== snapshot;

  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  if (loaded.isError) return <div className="page"><ErrorState message={loaded.error.message} onRetry={() => loaded.refetch()} /></div>;
  if (!doc || !tree || !current || !types.data || !loaded.data) return <div className="page"><p className="state">{c('common.loading')}</p></div>;
  const writable = loaded.data.writable;

  const commit = (confirm: string[]) =>
    save.mutate({ document: current, confirm }, {
      onSuccess: (r) => {
        setRemoving(null);
        reset(r.definition.document);
        toast.show(c('defs.saved', { name: r.definition.document.key }));
      },
      onError: (e) => {
        setRemoving(null);
        const body = e instanceof ApiError ? (e.body as { errors?: Record<string, string> } | undefined) : undefined;
        if (body?.errors) setErrors(body.errors);
        toast.show(body?.errors?._ ?? e.message, true);
      },
    });
  const review = () => {
    const gone = removedFields(loaded.data.document.layoutDefinitions, current.layoutDefinitions);
    if (gone.length) setRemoving(gone);
    else commit([]);
  };
  const importFile = async (file: File) => {
    try {
      const data = JSON.parse(await file.text()) as Partial<DefDocument>;
      if (!data || typeof data !== 'object' || !data.layoutDefinitions) throw new Error('not a definition');
      const next: DefDocument = { ...doc, ...data, key: doc.key } as DefDocument;
      setDoc(next);
      setTree(toEditTree(next.layoutDefinitions));
      toast.show(c('editor.imported', { file: file.name }));
    } catch {
      toast.show(c('editor.importFailed'), true);
    }
  };

  const settingsErrors = Object.fromEntries(Object.entries(errors).filter(([k]) => !k.startsWith('layout')));
  const settings = (
    <DefinitionSettings kind={kind} doc={doc} errors={settingsErrors} disabled={!writable} targets={list.data?.targets ?? []}
      onChange={(patch) => setDoc({ ...doc, ...patch })} />
  );

  return (
    <div className="page ce-page">
      <div className="page-head">
        <div>
          <Link to={`/class-editor/${kind}`} className="ce-back">← {c(`defs.${kind}`)}</Link>
          <h1 className="ce-title">
            <span className="mono">{doc.key}</span>
            {doc.title && <span className="muted ce-subtitle">{doc.title}</span>}
          </h1>
          <p className="muted small">{c(`defs.${kind}.one`)} · {countFields(tree)} {c('list.col.fields').toLowerCase()}</p>
        </div>
        <div className="head-actions">
          {dirty && <span className="ce-dirty">{c('editor.unsaved')}</span>}
          {dirty && <button type="button" className="btn" onClick={() => reset(loaded.data.document)}>{c('editor.discard')}</button>}
          <a className="btn" href={defExportUrl(bootstrap.apiBase, kind, key)} download>{c('editor.export')}</a>
          <button type="button" className="btn" disabled={!writable} onClick={() => fileInput.current?.click()}>{c('editor.import')}</button>
          <input ref={fileInput} type="file" accept="application/json,.json" hidden aria-hidden tabIndex={-1}
            onChange={(e) => { const f = e.target.files?.[0]; if (f) void importFile(f); e.target.value = ''; }} />
          <button type="button" className="icon-btn icon-danger" aria-label={c('defs.delete', { name: doc.key })} title={c('defs.delete', { name: doc.key })} disabled={!writable} onClick={() => setDeleting(true)}>
            <Glyph name="bin" />
          </button>
          <button type="button" className="btn btn-primary" disabled={!writable || !dirty || save.isPending} onClick={review}>
            {save.isPending ? c('editor.saving') : c('defs.save')}
          </button>
        </div>
      </div>

      {!writable && <p className="notice">{c('editor.readonly')}</p>}
      {Object.keys(errors).length > 0 && <p className="banner banner-error" role="alert">{errors._ ?? c('editor.errors')}</p>}

      <div className="panel ce-panel">
        <LayoutBuilder root={tree} types={allowed} classes={types.data.classes} errors={errors} disabled={!writable} onChange={setTree} rootSettings={settings} />
      </div>

      {removing && (
        <Dialog.Root open onOpenChange={(o) => !o && setRemoving(null)}>
          <Dialog.Portal>
            <Dialog.Overlay className="overlay" />
            <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
              <Dialog.Title className="dialog-title">{c('defs.removedTitle')}</Dialog.Title>
              <p>{c('defs.removedBody', { name: doc.key })}</p>
              <ul className="ce-removed">{removing.map((n) => <li key={n} className="mono">{n}</li>)}</ul>
              <div className="dialog-actions">
                <button type="button" className="btn" onClick={() => setRemoving(null)}>{c('common.cancel')}</button>
                <button type="button" className="btn btn-danger" disabled={save.isPending} onClick={() => commit(removing)}>{c('defs.removeAndSave')}</button>
              </div>
            </Dialog.Content>
          </Dialog.Portal>
        </Dialog.Root>
      )}
      {deleting && (
        <DeleteDialog name={doc.key} busy={remove.isPending} error={remove.error?.message} onClose={() => setDeleting(false)}
          onConfirm={(confirm) => remove.mutate({ key, confirm }, { onSuccess: () => navigate(`/class-editor/${kind}`) })} />
      )}
      {toast.node}
    </div>
  );
}

function DefinitionSettings({ kind, doc, errors, disabled, targets, onChange }: {
  kind: DefKind;
  doc: DefDocument;
  errors: Record<string, string>;
  disabled: boolean;
  targets: { classname: string; fields: string[] }[];
  onChange: (patch: Partial<DefDocument>) => void;
}) {
  const { c } = useClassText();
  const text = (name: 'title' | 'group' | 'parentClass' | 'implementsInterfaces', label: string, mono = false) => (
    <label className="field">
      <span>{label}</span>
      <input className={`input${mono ? ' mono' : ''}`} value={doc[name]} disabled={disabled} aria-invalid={!!errors[name]} onChange={(e) => onChange({ [name]: e.target.value })} />
      {errors[name] && <span className="form-error">{errors[name]}</span>}
    </label>
  );
  return (
    <section className="ce-settings stack" aria-label={c('defs.settings')}>
      <h2 className="ce-h">{c('defs.settings')}</h2>
      {text('title', c('create.label'))}
      {text('group', c('list.col.group'))}
      {text('parentClass', c('defs.parentClass'), true)}
      {text('implementsInterfaces', c('defs.interfaces'), true)}
      {kind === 'objectbricks' && (
        <AllowedIn value={doc.classDefinitions ?? []} targets={targets} errors={errors} disabled={disabled} onChange={(classDefinitions) => onChange({ classDefinitions })} />
      )}
    </section>
  );
}

function AllowedIn({ value, targets, errors, disabled, onChange }: {
  value: BrickTarget[];
  targets: { classname: string; fields: string[] }[];
  errors: Record<string, string>;
  disabled: boolean;
  onChange: (v: BrickTarget[]) => void;
}) {
  const { c } = useClassText();
  const options = targets.flatMap((t) => t.fields.map((f) => `${t.classname}.${f}`));
  const taken = new Set(value.map((v) => `${v.classname}.${v.fieldname}`));
  const free = options.filter((o) => !taken.has(o));
  return (
    <fieldset className="ce-allowed">
      <legend>{c('defs.allowedIn')}</legend>
      <p className="muted small">{options.length ? c('defs.allowedInHint') : c('defs.allowedInNone')}</p>
      <ul>
        {value.map((v, i) => (
          <li key={`${v.classname}.${v.fieldname}`}>
            <span className="mono">{v.classname}.{v.fieldname}</span>
            {errors[`classDefinitions.${i}`] && <span className="form-error">{errors[`classDefinitions.${i}`]}</span>}
            <button type="button" className="icon-btn" disabled={disabled} aria-label={c('defs.removeTarget', { name: `${v.classname}.${v.fieldname}` })}
              onClick={() => onChange(value.filter((_, j) => j !== i))}>×</button>
          </li>
        ))}
      </ul>
      {free.length > 0 && (
        <select className="input" aria-label={c('defs.addTarget')} disabled={disabled} value=""
          onChange={(e) => { const [classname, fieldname] = e.target.value.split('.'); if (classname) onChange([...value, { classname, fieldname }]); }}>
          <option value="">{c('defs.addTarget')}…</option>
          {free.map((o) => <option key={o} value={o}>{o}</option>)}
        </select>
      )}
    </fieldset>
  );
}

/** Deleting that loses data: the name is typed to confirm. */
export function DeleteDialog({ name, busy, error, body, confirmLabel, onClose, onConfirm }: { name: string; busy: boolean; error?: string; body?: string; confirmLabel?: string; onClose: () => void; onConfirm: (typed: string) => void }) {
  const { c } = useClassText();
  const [typed, setTyped] = useState('');
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{c('defs.delete', { name })}</Dialog.Title>
          <p>{body ?? c('defs.deleteBody', { name })}</p>
          <label className="field">
            <span>{confirmLabel ?? c('defs.deleteConfirm')}</span>
            <input className="input mono" autoFocus value={typed} onChange={(e) => setTyped(e.target.value)} />
          </label>
          {error && <p className="form-error" role="alert">{error}</p>}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
            <button type="button" className="btn btn-danger" disabled={typed !== name || busy} onClick={() => onConfirm(typed)}>{c('defs.delete', { name })}</button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
