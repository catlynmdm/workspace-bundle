import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { ErrorState } from '../components/States';
import { Icon } from '../layout/icons';
import { useI18n } from '../i18n';
import { Glyph, fieldErrors, useToast } from '../access/ui';
import { DefinitionNav } from './DefinitionPages';
import {
  moveOption, useCreateSelectOptionSet, useDeleteSelectOptionSet, useSaveSelectOptionSet, useSelectOptionSet, useSelectOptionSets,
  type OptionUsage, type SelectOptionSet,
} from './selectOptions';
import { useClassText } from './text';
import './classes.css';

function UsageTags({ usage }: { usage: OptionUsage[] }) {
  const { c } = useClassText();
  if (!usage.length) return <span className="muted">{c('defs.unused')}</span>;
  return <>{usage.map((u) => <span key={`${u.kind}.${u.class}.${u.field}`} className="tag tag-xs mono" title={c(`so.kind.${u.kind}`)}>{u.class}.{u.field}</span>)}</>;
}

export function SelectOptionsListPage() {
  const { c } = useClassText();
  const { number } = useI18n();
  const list = useSelectOptionSets();
  const [q, setQ] = useState('');
  const [creating, setCreating] = useState(false);
  const rows = list.data?.selectOptions ?? [];
  const visible = rows.filter((x) => !q || `${x.id} ${x.group}`.toLowerCase().includes(q.toLowerCase()));

  return (
    <div className="page ce-page">
      <DefinitionNav />
      <div className="page-head">
        <div>
          <h1>{c('defs.selectoptions')}</h1>
          <p className="muted">{list.data ? c('so.subtitle', { n: rows.length }) : ' '}</p>
        </div>
        <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}><Glyph name="plus" /> {c('so.one')}</button>
      </div>
      <div className="panel ce-panel">
        <div className="toolbar">
          <div className="searchbox">
            <span className="searchbox-icon"><Icon name="search" size={16} /></span>
            <input type="search" className="input" placeholder={c('so.search')} aria-label={c('so.search')} value={q} onChange={(e) => setQ(e.target.value)} />
          </div>
        </div>
        {list.isError ? <ErrorState message={list.error.message} onRetry={() => list.refetch()} /> : (
          <div className="table-scroll">
            <table className="ce-table">
              <thead>
                <tr>
                  <th scope="col">{c('so.id')}</th>
                  <th scope="col">{c('list.col.group')}</th>
                  <th scope="col" className="num">{c('so.options')}</th>
                  <th scope="col">{c('defs.col.usage')}</th>
                </tr>
              </thead>
              <tbody>
                {visible.map((x) => (
                  <tr key={x.id}>
                    <td>
                      <Link to={`/class-editor/selectoptions/${encodeURIComponent(x.id)}`} className="ce-classlink"><span className="mono">{x.id}</span></Link>
                      {!x.writable && <span className="tag tag-xs">{c('list.readonly')}</span>}
                    </td>
                    <td className="muted">{x.group}</td>
                    <td className="num">{number(x.options)}</td>
                    <td><UsageTags usage={x.usage} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
            {list.isLoading && <p className="state">{c('common.loading')}</p>}
            {list.data && visible.length === 0 && <p className="state">{rows.length ? c('list.empty') : c('defs.empty')}</p>}
          </div>
        )}
      </div>
      {creating && <CreateDialog onClose={() => setCreating(false)} />}
    </div>
  );
}

function CreateDialog({ onClose }: { onClose: () => void }) {
  const { c } = useClassText();
  const navigate = useNavigate();
  const create = useCreateSelectOptionSet();
  const [id, setId] = useState('');
  const [group, setGroup] = useState('');
  const errors = fieldErrors(create.error);
  const submit = (e: FormEvent) => {
    e.preventDefault();
    create.mutate({ id: id.trim(), group: group.trim() }, {
      onSuccess: (r) => navigate(`/class-editor/selectoptions/${encodeURIComponent(r.id)}`),
    });
  };
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <form className="stack" onSubmit={submit}>
            <Dialog.Title className="dialog-title">{c('so.one')}</Dialog.Title>
            <label className="field">
              <span>{c('so.id')}</span>
              <input className="input mono" required autoFocus pattern="[A-Z][A-Za-z0-9]*" value={id} onChange={(e) => setId(e.target.value)} aria-invalid={!!errors.id} />
              <small className="muted">{c('so.idHint')}</small>
              {errors.id && <span className="form-error">{errors.id}</span>}
            </label>
            <label className="field">
              <span>{c('list.col.group')}</span>
              <input className="input" value={group} onChange={(e) => setGroup(e.target.value)} />
            </label>
            {create.isError && !errors.id && <div className="form-error" role="alert">{create.error.message}</div>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={create.isPending}>{c('defs.createAction')}</button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

type Draft = Pick<SelectOptionSet, 'group' | 'useTraits' | 'implementsInterfaces' | 'options'>;
const draftOf = (s: SelectOptionSet): Draft => ({ group: s.group, useTraits: s.useTraits, implementsInterfaces: s.implementsInterfaces, options: s.options });

export function SelectOptionsEditorPage() {
  const { id = '' } = useParams();
  const { c } = useClassText();
  const navigate = useNavigate();
  const loaded = useSelectOptionSet(id);
  const save = useSaveSelectOptionSet(id);
  const remove = useDeleteSelectOptionSet();
  const toast = useToast();
  const [draft, setDraft] = useState<Draft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    if (loaded.data && !draft) setDraft(draftOf(loaded.data));
  }, [loaded.data, draft]);

  const dirty = !!draft && !!loaded.data && JSON.stringify(draft) !== JSON.stringify(draftOf(loaded.data));
  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  if (loaded.isError) return <div className="page"><ErrorState message={loaded.error.message} onRetry={() => loaded.refetch()} /></div>;
  if (!loaded.data || !draft) return <div className="page"><p className="state">{c('common.loading')}</p></div>;
  const set = loaded.data;
  const disabled = !set.writable;
  const options = draft.options;
  const setOptions = (next: Draft['options']) => setDraft({ ...draft, options: next });
  const edit = (i: number, patch: Partial<Draft['options'][number]>) => setOptions(options.map((o, j) => (j === i ? { ...o, ...patch } : o)));
  const err = (key: string) => errors[key];

  const commit = () =>
    save.mutate(draft, {
      onSuccess: (r) => {
        setDraft(draftOf(r));
        setErrors({});
        toast.show(c('defs.saved', { name: r.id }));
      },
      onError: (e) => {
        const body = e instanceof ApiError ? (e.body as { errors?: Record<string, string> } | undefined) : undefined;
        if (body?.errors) setErrors(body.errors);
        toast.show(body?.errors?._ ?? e.message, true);
      },
    });
  const text = (key: 'group' | 'useTraits' | 'implementsInterfaces', label: string, mono = false) => (
    <label className="field">
      <span>{label}</span>
      <input className={`input${mono ? ' mono' : ''}`} value={draft[key]} disabled={disabled} aria-invalid={!!err(key)} onChange={(e) => setDraft({ ...draft, [key]: e.target.value })} />
      {err(key) && <span className="form-error">{err(key)}</span>}
    </label>
  );

  return (
    <div className="page ce-page">
      <div className="page-head">
        <div>
          <Link to="/class-editor/selectoptions" className="ce-back">← {c('defs.selectoptions')}</Link>
          <h1 className="ce-title"><span className="mono">{set.id}</span></h1>
          <p className="muted small">{c('so.one')} · <span className="mono">{set.enumName}</span></p>
        </div>
        <div className="head-actions">
          {dirty && <span className="ce-dirty">{c('editor.unsaved')}</span>}
          {dirty && <button type="button" className="btn" onClick={() => { setDraft(draftOf(set)); setErrors({}); }}>{c('editor.discard')}</button>}
          <button type="button" className="icon-btn icon-danger" aria-label={c('defs.delete', { name: set.id })} title={set.usage.length ? c('so.inUse') : c('defs.delete', { name: set.id })}
            disabled={disabled || set.usage.length > 0} onClick={() => setDeleting(true)}>
            <Glyph name="bin" />
          </button>
          <button type="button" className="btn btn-primary" disabled={disabled || !dirty || save.isPending} onClick={commit}>
            {save.isPending ? c('editor.saving') : c('defs.save')}
          </button>
        </div>
      </div>

      {disabled && <p className="notice">{c('editor.readonly')}</p>}
      {Object.keys(errors).length > 0 && <p className="banner banner-error" role="alert">{errors._ ?? c('editor.errors')}</p>}

      <div className="so-layout">
        <section className="panel so-options" aria-label={c('so.options')}>
          <h2 className="ce-h">{c('so.options')}</h2>
          <table className="ce-options so-table">
            <thead>
              <tr>
                <th scope="col">{c('so.value')}</th>
                <th scope="col">{c('so.label')}</th>
                <th scope="col">{c('so.name')}</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {options.map((o, i) => (
                <tr key={i} className={err(`options.${i}.value`) || err(`options.${i}.name`) ? 'has-error' : undefined}>
                  <td>
                    <input className="input input-sm mono" aria-label={`${c('so.value')} ${i + 1}`} value={o.value} disabled={disabled} aria-invalid={!!err(`options.${i}.value`)}
                      onChange={(e) => edit(i, { value: e.target.value })} />
                    {err(`options.${i}.value`) && <span className="form-error">{err(`options.${i}.value`)}</span>}
                  </td>
                  <td>
                    <input className="input input-sm" aria-label={`${c('so.label')} ${i + 1}`} value={o.label} disabled={disabled} placeholder={o.value}
                      onChange={(e) => edit(i, { label: e.target.value })} />
                  </td>
                  <td>
                    <input className="input input-sm mono" aria-label={`${c('so.name')} ${i + 1}`} value={o.name} disabled={disabled} aria-invalid={!!err(`options.${i}.name`)}
                      onChange={(e) => edit(i, { name: e.target.value })} />
                    {err(`options.${i}.name`) && <span className="form-error">{err(`options.${i}.name`)}</span>}
                  </td>
                  <td className="so-row-actions">
                    <button type="button" className="icon-btn" aria-label={c('stores.up', { name: o.value || String(i + 1) })} disabled={disabled || i === 0}
                      onClick={() => setOptions(moveOption(options, i, -1))}>↑</button>
                    <button type="button" className="icon-btn" aria-label={c('stores.down', { name: o.value || String(i + 1) })} disabled={disabled || i === options.length - 1}
                      onClick={() => setOptions(moveOption(options, i, 1))}>↓</button>
                    <button type="button" className="icon-btn icon-danger" aria-label={c('settings.removeOption', { n: i + 1 })} disabled={disabled}
                      onClick={() => setOptions(options.filter((_, j) => j !== i))}><Glyph name="bin" size={14} /></button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {options.length === 0 && <p className="muted">{c('so.noOptions')}</p>}
          <button type="button" className="btn btn-sm" disabled={disabled} onClick={() => setOptions([...options, { value: '', label: '', name: '' }])}>
            <Glyph name="plus" size={14} /> {c('settings.addOption')}
          </button>
          <p className="muted small">{c('so.nameHint')}</p>
        </section>

        <aside className="panel so-side stack">
          <h2 className="ce-h">{c('defs.settings')}</h2>
          {text('group', c('list.col.group'))}
          {text('useTraits', c('so.traits'), true)}
          {text('implementsInterfaces', c('defs.interfaces'), true)}
          <div>
            <h3 className="small">{c('defs.col.usage')}</h3>
            <UsageTags usage={set.usage} />
            {set.usage.length > 0 && <p className="muted small">{c('so.inUse')}</p>}
          </div>
        </aside>
      </div>

      {deleting && (
        <Dialog.Root open onOpenChange={(o) => !o && setDeleting(false)}>
          <Dialog.Portal>
            <Dialog.Overlay className="overlay" />
            <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
              <Dialog.Title className="dialog-title">{c('defs.delete', { name: set.id })}</Dialog.Title>
              <p>{c('so.deleteBody', { name: set.id })}</p>
              {remove.isError && <p className="form-error" role="alert">{remove.error.message}</p>}
              <div className="dialog-actions">
                <button type="button" className="btn" onClick={() => setDeleting(false)}>{c('common.cancel')}</button>
                <button type="button" className="btn btn-danger" disabled={remove.isPending}
                  onClick={() => remove.mutate(set.id, { onSuccess: () => navigate('/class-editor/selectoptions') })}>{c('defs.delete', { name: set.id })}</button>
              </div>
            </Dialog.Content>
          </Dialog.Portal>
        </Dialog.Root>
      )}
      {toast.node}
    </div>
  );
}
