import { useMemo, useState } from 'react';
import { bootstrap } from '../bootstrap';
import { Icon } from '../layout/icons';
import { useI18n } from '../i18n';
import { ErrorState } from '../components/States';
import { useAccessMeta, useSaveUser, useUsers, type UserFilters } from './api';
import { useAccessText } from './text';
import { Avatar, Glyph, Switch, avatarUrl, useToast } from './ui';
import { UserDialog } from './UserDialog';
import { ResetPasswordDialog } from './ResetPasswordDialog';
import type { UserSummary } from './types';
import './access.css';

export function UsersPage() {
  const { a } = useAccessText();
  const { relative, date, number } = useI18n();
  const [filters, setFilters] = useState<UserFilters>({ status: 'all' });
  const users = useUsers(filters);
  const all = useUsers({ status: 'all' });
  const meta = useAccessMeta();
  const save = useSaveUser();
  const toast = useToast();
  const [editing, setEditing] = useState<number | 'new' | null>(null);
  const [resetting, setResetting] = useState<UserSummary | null>(null);

  const roleName = useMemo(() => new Map(meta.data?.roles.map((r) => [r.id, r.name])), [meta.data]);
  const counts = all.data && {
    n: number(all.data.length),
    a: number(all.data.filter((u) => u.active).length),
    f: number(all.data.filter((u) => u.twoFactor).length),
  };

  const setActive = (user: UserSummary, active: boolean) =>
    save.mutate({ id: user.id, input: { active } }, {
      onSuccess: () => toast.show(a('user.saved', { name: user.username })),
      onError: (e) => toast.show(e.message, true),
    });

  return (
    <div className="page acc-page">
      <div className="page-head">
        <div>
          <h1>{a('users.title')}</h1>
          <p className="muted">{counts ? a('users.subtitle', counts) : ' '}</p>
        </div>
        <button type="button" className="btn btn-primary" onClick={() => setEditing('new')}>
          <Glyph name="plus" /> {a('users.create')}
        </button>
      </div>

      <div className="panel acc-panel">
        <div className="toolbar acc-toolbar">
          <div className="searchbox">
            <span className="searchbox-icon"><Icon name="search" size={16} /></span>
            <input className="input" type="search" placeholder={a('users.search')} aria-label={a('users.search')}
              value={filters.q ?? ''} onChange={(e) => setFilters({ ...filters, q: e.target.value })} />
          </div>
          <select className="input acc-select" aria-label={a('users.anyRole')} value={filters.role ?? ''}
            onChange={(e) => setFilters({ ...filters, role: e.target.value ? Number(e.target.value) : undefined })}>
            <option value="">{a('users.anyRole')}</option>
            {meta.data?.roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
          </select>
          <select className="input acc-select" aria-label={a('users.kind')} value={filters.kind ?? 'all'}
            onChange={(e) => setFilters({ ...filters, kind: e.target.value as 'all' | 'admin' | 'user' })}>
            <option value="all">{a('users.kind.all')}</option>
            <option value="admin">{a('users.kind.admin')}</option>
            <option value="user">{a('users.kind.user')}</option>
          </select>
          <div className="segmented" role="group" aria-label={a('users.col.status')}>
            {(['all', 'active', 'inactive'] as const).map((s) => (
              <button key={s} type="button" aria-pressed={filters.status === s} className={filters.status === s ? 'is-on' : undefined}
                onClick={() => setFilters({ ...filters, status: s })}>
                {a(`users.${s}`)}
              </button>
            ))}
          </div>
        </div>

        {users.isError ? (
          <ErrorState message={users.error.message} onRetry={() => users.refetch()} />
        ) : (
          <div className="table-scroll">
            <table className="acc-table">
              <thead>
                <tr>
                  <th scope="col">{a('users.col.name')}</th>
                  <th scope="col">{a('users.col.username')}</th>
                  <th scope="col">{a('users.col.roles')}</th>
                  <th scope="col">{a('users.col.lastLogin')}</th>
                  <th scope="col">{a('users.col.2fa')}</th>
                  <th scope="col">{a('users.col.status')}</th>
                  <th scope="col"><span className="sr-only">{a('users.edit', { name: '' })}</span></th>
                </tr>
              </thead>
              <tbody>
                {users.data?.map((u) => {
                  const me = u.id === bootstrap.user.id;
                  const display = u.name || u.username;
                  return (
                    <tr key={u.id} className={u.active ? undefined : 'is-inactive'}>
                      <td>
                        <button type="button" className="acc-person" onClick={() => setEditing(u.id)}>
                          <Avatar name={display} muted={!u.active} src={u.avatar ? avatarUrl(u.id) : null} />
                          <span>
                            <span className="acc-person-name">
                              {display}
                              {me && <span className="tag tag-xs">{a('users.you')}</span>}
                              {u.admin && <span className="tag tag-xs acc-admin">{a('users.admin')}</span>}
                            </span>
                            {u.email && <span className="muted small">{u.email}</span>}
                          </span>
                        </button>
                      </td>
                      <td className="mono">{u.username}</td>
                      <td>
                        <span className="chips">
                          {u.roles.map((id) => <span key={id} className="chip">{roleName.get(id) ?? `#${id}`}</span>)}
                        </span>
                      </td>
                      <td>
                        {u.lastLogin ? (
                          <span className="two-line">
                            <span>{relative(u.lastLogin)}</span>
                            <span className="two-line-sub">{date(u.lastLogin, true)}</span>
                          </span>
                        ) : (
                          <span className="muted">{a('users.never')}</span>
                        )}
                      </td>
                      <td>
                        <span className={u.twoFactor ? 'acc-2fa is-on' : 'acc-2fa'} title={a(u.twoFactor ? 'users.twoFactorOn' : 'users.twoFactorOff')}>
                          <Icon name="shield" size={16} />
                          <span className="sr-only">{a(u.twoFactor ? 'users.twoFactorOn' : 'users.twoFactorOff')}</span>
                        </span>
                      </td>
                      <td>
                        <span className="acc-status">
                          <Switch on={u.active} disabled={me || save.isPending}
                            label={a(u.active ? 'users.deactivate' : 'users.activate', { name: display })}
                            onChange={(v) => setActive(u, v)} />
                          <span className={u.active ? undefined : 'muted'}>{a(u.active ? 'users.active' : 'users.inactive')}</span>
                        </span>
                      </td>
                      <td>
                        <span className="row-actions">
                        <button type="button" className="icon-btn" aria-label={a('users.edit', { name: display })} onClick={() => setEditing(u.id)}>
                          <Glyph name="pencil" />
                        </button>
                        <button type="button" className="icon-btn" aria-label={`${a('users.resetPassword')}: ${display}`} onClick={() => setResetting(u)}>
                          <Icon name="key" size={16} />
                        </button>
                        </span>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
            {users.data?.length === 0 && <p className="state">{a('users.empty')}</p>}
            {users.isLoading && <p className="state">{a('common.loading')}</p>}
          </div>
        )}
      </div>

      {editing !== null && meta.data && (
        <UserDialog id={editing === 'new' ? null : editing} meta={meta.data}
          onClose={() => setEditing(null)}
          onSaved={(text, warn) => toast.show(text, warn)}
          onCreated={(id) => setEditing(id)} />
      )}
      {resetting && <ResetPasswordDialog user={resetting} onClose={() => setResetting(null)} />}
      {toast.node}
    </div>
  );
}
