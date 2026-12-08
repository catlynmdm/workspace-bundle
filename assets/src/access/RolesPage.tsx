import { useEffect, useState, type FormEvent } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useQueries } from '@tanstack/react-query';
import { api } from '../api/client';
import { Icon } from '../layout/icons';
import { ErrorState } from '../components/States';
import { useAccessMeta, useAudit, useDeleteRole, useRole, useRoles, useSaveRole } from './api';
import { AllowedEditor, AuditList, ModuleMatrix, PermissionList, WorkspacesEditor } from './editors';
import { useAccessText } from './text';
import { Confirm, Glyph, Tabs, TriCheck, fieldErrors, useToast } from './ui';
import type { AccessMeta, AccessState, RoleDetail, RoleSummary } from './types';
import './access.css';

type PageTab = 'roles' | 'catalogue' | 'audit';
type EditorTab = 'matrix' | 'permissions' | 'workspaces' | 'allowed';

export function RolesPage() {
  const { a } = useAccessText();
  const roles = useRoles();
  const meta = useAccessMeta();
  const toast = useToast();
  const [tab, setTab] = useState<PageTab>('roles');
  const [selected, setSelected] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);

  useEffect(() => {
    if (selected === null && roles.data?.length) setSelected(roles.data[0].id);
    if (selected !== null && roles.data && !roles.data.some((r) => r.id === selected)) setSelected(roles.data[0]?.id ?? null);
  }, [roles.data, selected]);

  return (
    <div className="page acc-page">
      <div className="page-head">
        <div>
          <h1>{a('roles.title')}</h1>
          <p className="muted">{a('roles.subtitle')}</p>
        </div>
      </div>
      <div className="panel acc-panel">
        <Tabs label={a('roles.title')} value={tab} onChange={setTab} tabs={[
          { id: 'roles', label: a('roles.tab.roles'), count: roles.data?.length },
          { id: 'catalogue', label: a('roles.tab.catalogue') },
          { id: 'audit', label: a('roles.tab.audit') },
        ]} />
        {roles.isError && <ErrorState message={roles.error.message} onRetry={() => roles.refetch()} />}
        {tab === 'roles' && roles.data && meta.data && (
          <div className="acc-split">
            <nav className="acc-rolelist" aria-label={a('roles.tab.roles')}>
              {roles.data.length === 0 && <p className="muted small acc-pad">{a('roles.empty')}</p>}
              <ul>
                {roles.data.map((r) => (
                  <li key={r.id}>
                    <button type="button" className={r.id === selected ? 'is-on' : undefined} aria-current={r.id === selected || undefined}
                      onClick={() => setSelected(r.id)}>
                      <span className="acc-role-icon"><Icon name="shield" size={16} /></span>
                      <span className="grow">
                        <span className="acc-role-name">{r.name}</span>
                        <span className="muted small">{a('roles.count', { u: r.users, p: r.permissions })}</span>
                      </span>
                      {r.locked && <span title={a('roles.locked')}><Icon name="lock" size={14} /></span>}
                    </button>
                  </li>
                ))}
              </ul>
              <button type="button" className="btn acc-create" onClick={() => setCreating(true)}>
                <Glyph name="plus" /> {a('roles.create')}
              </button>
            </nav>
            <section className="acc-roleedit">
              {selected === null ? <p className="state">{a('roles.pick')}</p> : (
                <RoleEditor key={selected} id={selected} meta={meta.data} onToast={toast.show} onSelect={setSelected} />
              )}
            </section>
          </div>
        )}
        {tab === 'catalogue' && roles.data && meta.data && <PermissionCatalogue roles={roles.data} meta={meta.data} onToast={toast.show} />}
        {tab === 'audit' && <RoleAudit />}
      </div>
      {creating && <CreateRoleDialog onClose={() => setCreating(false)} onCreated={(id) => { setCreating(false); setSelected(id); }} />}
      {toast.node}
    </div>
  );
}

interface Draft {
  name: string;
  description: string;
  locked: boolean;
  state: AccessState;
}

const toDraft = (r: RoleDetail): Draft => ({ name: r.name, description: r.description, locked: r.locked, state: r.state });

function RoleEditor({ id, meta, onToast, onSelect }: { id: number; meta: AccessMeta; onToast: (text: string, warn?: boolean) => void; onSelect: (id: number) => void }) {
  const { a } = useAccessText();
  const role = useRole(id);
  const save = useSaveRole();
  const remove = useDeleteRole();
  const [draft, setDraft] = useState<Draft | null>(null);
  const [tab, setTab] = useState<EditorTab>('matrix');
  const [confirmDelete, setConfirmDelete] = useState(false);

  useEffect(() => {
    if (role.data) setDraft(toDraft(role.data));
  }, [role.data]);

  if (role.isError) return <ErrorState message={role.error.message} onRetry={() => role.refetch()} />;
  if (!role.data || !draft) return <p className="muted acc-pad">{a('common.loading')}</p>;

  const readOnly = role.data.locked && !meta.actor.admin;
  const dirty = JSON.stringify(draft) !== JSON.stringify(toDraft(role.data));
  const errors = fieldErrors(save.error);
  const setState = (state: AccessState) => setDraft({ ...draft, state });

  const submit = () =>
    save.mutate({ id, input: { ...draft.state, name: draft.name.trim(), description: draft.description, ...(meta.actor.admin ? { locked: draft.locked } : {}) } }, {
      onSuccess: (r) => onToast(a('roles.saved', { name: r.role.name })),
    });

  const duplicate = () =>
    save.mutate({ id: null, input: { name: a('roles.duplicateName', { name: role.data!.name }).slice(0, 50), copyFrom: id, description: draft.description } }, {
      onSuccess: (r) => onSelect(r.role.id),
      onError: (e) => onToast(e.message, true),
    });

  return (
    <div className="stack">
      <div className="acc-rolehead">
        <div className="grow">
          <input className="input acc-rolename" aria-label={a('roles.name')} value={draft.name} disabled={readOnly}
            onChange={(e) => setDraft({ ...draft, name: e.target.value })} aria-invalid={!!errors.name} />
          {errors.name && <div className="form-error">{errors.name}</div>}
          <div className="muted small">{a('roles.count', { u: role.data.users, p: draft.state.permissions.length })}</div>
        </div>
        <button type="button" className="btn btn-sm" onClick={duplicate} disabled={save.isPending}><Glyph name="copy" size={14} /> {a('roles.duplicate')}</button>
        <button type="button" className="icon-btn icon-danger" aria-label={a('roles.delete')} disabled={readOnly} onClick={() => setConfirmDelete(true)}>
          <Glyph name="bin" />
        </button>
      </div>
      {readOnly && <p className="notice"><Icon name="lock" size={14} /> {a('roles.locked')}</p>}
      <label className="field">
        <span>{a('roles.description')}</span>
        <textarea className="input" rows={3} value={draft.description} disabled={readOnly} onChange={(e) => setDraft({ ...draft, description: e.target.value })} />
      </label>
      {meta.actor.admin && (
        <label className="check">
          <input type="checkbox" checked={draft.locked} onChange={(e) => setDraft({ ...draft, locked: e.target.checked })} />
          <Icon name="lock" size={14} /> {a('roles.lock')}
        </label>
      )}
      <Tabs label={draft.name} value={tab} onChange={setTab} tabs={[
        { id: 'matrix', label: a('roles.tab.matrix') },
        { id: 'permissions', label: a('roles.tab.permissions'), count: draft.state.permissions.length },
        { id: 'workspaces', label: a('roles.tab.workspaces') },
        { id: 'allowed', label: a('roles.tab.allowed') },
      ]} />
      {tab === 'matrix' && <ModuleMatrix state={draft.state} meta={meta} disabled={readOnly} onChange={setState} />}
      {tab === 'permissions' && <PermissionList state={draft.state} meta={meta} disabled={readOnly} onChange={setState} />}
      {tab === 'workspaces' && <WorkspacesEditor state={draft.state} meta={meta} disabled={readOnly} errors={errors} onChange={setState} />}
      {tab === 'allowed' && <AllowedEditor state={draft.state} meta={meta} disabled={readOnly} onChange={setState} />}
      {save.isError && <div className="form-error" role="alert">{save.error.message}</div>}
      <div className="acc-savebar">
        {dirty && <span className="muted small">{a('roles.unsaved')}</span>}
        <button type="button" className="btn" disabled={!dirty} onClick={() => setDraft(toDraft(role.data!))}>{a('roles.reset')}</button>
        <button type="button" className="btn btn-primary" disabled={!dirty || readOnly || save.isPending} onClick={submit}>
          {save.isPending ? a('common.saving') : a('roles.save')}
        </button>
      </div>
      <Confirm open={confirmDelete} danger title={a('roles.delete')} action={a('common.delete')}
        body={a('roles.deleteConfirm', { name: role.data.name, n: role.data.users })} busy={remove.isPending}
        onClose={() => setConfirmDelete(false)}
        onConfirm={() => remove.mutate(id, { onSuccess: () => setConfirmDelete(false), onError: (e) => onToast(e.message, true) })} />
    </div>
  );
}

function CreateRoleDialog({ onClose, onCreated }: { onClose: () => void; onCreated: (id: number) => void }) {
  const { a } = useAccessText();
  const save = useSaveRole();
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const errors = fieldErrors(save.error);
  const submit = (e: FormEvent) => {
    e.preventDefault();
    save.mutate({ id: null, input: { name: name.trim(), description } }, { onSuccess: (r) => onCreated(r.role.id) });
  };
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <form onSubmit={submit} className="stack">
            <Dialog.Title className="dialog-title">{a('roles.createTitle')}</Dialog.Title>
            <label className="field">
              <span>{a('roles.name')}</span>
              <input className="input mono" required maxLength={50} autoFocus pattern="[A-Za-z0-9._~@\-]+" value={name}
                onChange={(e) => setName(e.target.value)} aria-invalid={!!errors.name} />
              <small className="muted">{a('roles.nameHint')}</small>
              {errors.name && <span className="form-error">{errors.name}</span>}
            </label>
            <label className="field">
              <span>{a('roles.description')}</span>
              <textarea className="input" rows={3} value={description} onChange={(e) => setDescription(e.target.value)} />
            </label>
            {save.isError && !errors.name && <div className="form-error" role="alert">{save.error.message}</div>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>{a('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={save.isPending}>{a('roles.create')}</button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

/** Permission × role grid: every key in rows, every role in columns, saved in one go. */
function PermissionCatalogue({ roles, meta, onToast }: { roles: RoleSummary[]; meta: AccessMeta; onToast: (text: string, warn?: boolean) => void }) {
  const { a, describe, group } = useAccessText();
  const save = useSaveRole();
  const details = useQueries({
    queries: roles.map((r) => ({
      queryKey: ['access', 'role', r.id],
      queryFn: () => api<{ role: RoleDetail }>(`/access/roles/${r.id}`).then((x) => x.role),
    })),
  });
  const loaded = details.every((d) => d.data);
  const saved = (id: number) => details.find((d) => d.data?.id === id)?.data?.state.permissions ?? [];
  // Only the edited roles are held here; the rest read straight from the query cache.
  const [edits, setEdits] = useState<Record<number, string[]>>({});
  const [groupFilter, setGroupFilter] = useState('');
  const [q, setQ] = useState('');
  const current = (id: number) => edits[id] ?? saved(id);

  const groups = [...new Set(meta.permissions.map((p) => p.group))];
  const visible = meta.permissions.filter((p) =>
    (!groupFilter || p.group === groupFilter) && (!q || `${p.key} ${p.label}`.toLowerCase().includes(q.toLowerCase())));
  const changed = roles.filter((r) => r.id in edits && JSON.stringify([...edits[r.id]].sort()) !== JSON.stringify([...saved(r.id)].sort()));
  const editable = (r: RoleSummary) => !r.locked || meta.actor.admin;

  const toggle = (roleId: number, key: string, on: boolean) =>
    setEdits((d) => {
      const keys = d[roleId] ?? saved(roleId);
      return { ...d, [roleId]: on ? [...keys, key] : keys.filter((k) => k !== key) };
    });
  const toggleColumn = (roleId: number, on: boolean) =>
    setEdits((d) => {
      const keys = new Set(d[roleId] ?? saved(roleId));
      visible.forEach((p) => (on ? keys.add(p.key) : keys.delete(p.key)));
      return { ...d, [roleId]: [...keys] };
    });

  const saveAll = async () => {
    const count = changed.length;
    try {
      for (const r of changed) {
        await save.mutateAsync({ id: r.id, input: { permissions: edits[r.id] } });
      }
      setEdits({});
      onToast(a('perm.savedAll', { n: count }));
    } catch (e) {
      onToast((e as Error).message, true);
    }
  };

  if (!roles.length) return <p className="state">{a('perm.noRoles')}</p>;
  if (!loaded) return <p className="muted acc-pad">{a('common.loading')}</p>;

  return (
    <div className="stack">
      <div className="toolbar acc-toolbar">
        <input className="input acc-filter" type="search" placeholder={a('perm.filter')} aria-label={a('perm.filter')} value={q} onChange={(e) => setQ(e.target.value)} />
        <select className="input acc-select" aria-label={a('perm.allGroups')} value={groupFilter} onChange={(e) => setGroupFilter(e.target.value)}>
          <option value="">{a('perm.allGroups')}</option>
          {groups.map((g) => <option key={g} value={g}>{group(g)}</option>)}
        </select>
        <span className="grow" />
        <button type="button" className="btn" disabled={!changed.length} onClick={() => setEdits({})}>{a('roles.reset')}</button>
        <button type="button" className="btn btn-primary" disabled={!changed.length || save.isPending} onClick={saveAll}>
          {a('perm.saveAll', { n: changed.length })}
        </button>
      </div>
      <div className="table-scroll acc-catalogue">
        <table className="acc-matrix">
          <thead>
            <tr>
              <th scope="col">{a('perm.permission')}</th>
              {roles.map((r) => {
                const keys = current(r.id);
                const on = visible.filter((p) => keys.includes(p.key)).length;
                return (
                  <th key={r.id} scope="col">
                    <span className="acc-colhead">
                      {r.locked && <Icon name="lock" size={12} />} {r.name}
                      <TriCheck checked={on === visible.length && on > 0} partial={on > 0} disabled={!editable(r)}
                        label={a('perm.toggleColumn', { name: r.name })} onChange={(v) => toggleColumn(r.id, v)} />
                    </span>
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>
            {visible.map((p) => (
              <tr key={p.key}>
                <th scope="row">
                  <span className="acc-perm-cell">
                    <span>{p.label} <code className="muted">{p.key}</code></span>
                    {describe(p.key) && <span className="muted small">{describe(p.key)}</span>}
                  </span>
                </th>
                {roles.map((r) => (
                  <td key={r.id}>
                    <input type="checkbox" className="acc-check" checked={current(r.id).includes(p.key)} disabled={!editable(r)}
                      aria-label={`${r.name}: ${p.label}`} onChange={(e) => toggle(r.id, p.key, e.target.checked)} />
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function RoleAudit() {
  const audit = useAudit('role', 'all');
  return (
    <div className="acc-pad">
      {audit.isError ? <ErrorState message={audit.error.message} onRetry={() => audit.refetch()} /> : <AuditList entries={audit.data} />}
    </div>
  );
}
