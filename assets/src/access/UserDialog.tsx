import { LANGUAGE_NAMES } from '../i18n';
import { useEffect, useState, type FormEvent } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { bootstrap } from '../bootstrap';
import { Icon } from '../layout/icons';
import { useAudit, useDeleteUser, useEffective, useResetTwoFactor, useSaveUser, useUser, useUserAvatar } from './api';
import { AllowedEditor, AuditList, EffectiveView, PermissionList, WorkspacesEditor } from './editors';
import { emptyState } from './matrix';
import { useAccessText } from './text';
import { Avatar, Confirm, Tabs, avatarUrl, fieldErrors } from './ui';
import type { AccessMeta, AccessState, UserDetail, UserInput } from './types';
import { LocaleSelect } from '../components/Flag';

type Tab = 'profile' | 'roles' | 'permissions' | 'workspaces' | 'allowed' | 'effective' | 'history';

interface Draft {
  username: string;
  firstname: string;
  lastname: string;
  email: string;
  language: string;
  contentLanguages: string[];
  password: string;
  admin: boolean;
  active: boolean;
  twoFactorRequired: boolean;
  invite: boolean;
  roles: number[];
  state: AccessState;
}

const blank = (): Draft => ({
  username: '', firstname: '', lastname: '', email: '', language: 'en', contentLanguages: [], password: '',
  admin: false, active: true, twoFactorRequired: false, invite: true, roles: [], state: emptyState(),
});

const fromUser = (u: UserDetail): Draft => ({
  username: u.username, firstname: u.firstname, lastname: u.lastname, email: u.email, language: u.language,
  contentLanguages: u.contentLanguages ?? [],
  password: '', admin: u.admin, active: u.active, twoFactorRequired: u.twoFactorRequired, invite: false,
  roles: u.roles, state: u.state,
});

export function UserDialog({ id, meta, onClose, onSaved, onCreated }: {
  id: number | null;
  meta: AccessMeta;
  onClose: () => void;
  onSaved: (message: string, warn?: boolean) => void;
  onCreated: (id: number) => void;
}) {
  const { a } = useAccessText();
  const user = useUser(id);
  const effective = useEffective(id);
  const audit = useAudit('user', id);
  const save = useSaveUser();
  const remove = useDeleteUser();
  const reset2fa = useResetTwoFactor();
  const avatar = useUserAvatar();
  const [avatarStamp, setAvatarStamp] = useState(0);
  const [tab, setTab] = useState<Tab>('profile');
  const [draft, setDraft] = useState<Draft>(blank);
  const [confirmDelete, setConfirmDelete] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    if (user.data) setDraft(fromUser(user.data));
  }, [user.data]);

  const creating = id === null;
  const me = id === bootstrap.user.id;
  const errors = fieldErrors(save.error);
  const name = user.data ? user.data.name || user.data.username : draft.username;
  const set = (patch: Partial<Draft>) => setDraft((d) => ({ ...d, ...patch }));

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const input: UserInput = {
      ...draft.state,
      firstname: draft.firstname,
      lastname: draft.lastname,
      email: draft.email,
      language: draft.language,
      contentLanguages: draft.contentLanguages,
      active: draft.active,
      twoFactorRequired: draft.twoFactorRequired,
      roles: draft.roles,
      ...(meta.actor.admin ? { admin: draft.admin } : {}),
      ...(draft.password ? { password: draft.password } : {}),
      ...(creating ? { username: draft.username.trim(), invite: draft.invite && !!draft.email } : {}),
    };
    save.mutate({ id, input }, {
      onSuccess: (r) => {
        if (creating) {
          const invited = 'invited' in r ? r.invited : undefined;
          const message = invited === false ? a('user.inviteFailed') : invited ? a('user.invited', { email: draft.email }) : a('user.created', { name: r.user.username });
          // the dialog stays open and hides the page's toast from screen readers, so say it here too
          setNotice(message);
          onSaved(message, invited === false);
          onCreated(r.user.id);
        } else {
          onSaved(a('user.saved', { name: r.user.username }));
          onClose();
        }
      },
    });
  };

  const tabs: { id: Tab; label: string; count?: number }[] = [
    { id: 'profile', label: a('user.tab.profile') },
    { id: 'roles', label: a('user.tab.roles'), count: draft.roles.length },
    { id: 'permissions', label: a('user.tab.permissions'), count: draft.state.permissions.length },
    { id: 'workspaces', label: a('user.tab.workspaces') },
    { id: 'allowed', label: a('user.tab.allowed') },
    ...(!creating ? [{ id: 'effective' as Tab, label: a('user.tab.effective') }, { id: 'history' as Tab, label: a('user.tab.history') }] : []),
  ];

  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog acc-dialog" aria-describedby={undefined}>
          <form onSubmit={submit} className="acc-dialog-form">
            <Dialog.Title className="dialog-title">{creating ? a('user.createTitle') : a('user.editTitle', { name })}</Dialog.Title>
            {!creating && user.isLoading ? (
              <p className="muted">{a('common.loading')}</p>
            ) : (
              <>
                <Tabs tabs={tabs} value={tab} onChange={setTab} label={a('user.editTitle', { name })} />
                {notice && <p className="notice" role="status">{notice}</p>}
                <div className="acc-dialog-body">
                  {draft.admin && ['permissions', 'workspaces', 'allowed'].includes(tab) && <p className="notice">{a('user.adminHasAll')}</p>}
                  {tab === 'profile' && (
                    <div className="stack">
                      {user.data && (
                        <div className="acc-avatar-edit">
                          <Avatar name={name} size={56} src={user.data.avatar ? avatarUrl(user.data.id, avatarStamp) : null} />
                          <div className="stack-sm">
                            <div className="row">
                              <label className="btn btn-sm">
                                <Icon name="upload" size={14} /> {a('user.avatarUpload')}
                                <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" className="sr-only"
                                  onChange={(e) => {
                                    const file = e.target.files?.[0];
                                    e.target.value = '';
                                    if (file) avatar.mutate({ id: user.data!.id, file }, { onSuccess: () => setAvatarStamp(Date.now()) });
                                  }} />
                              </label>
                              {user.data.avatar && (
                                <button type="button" className="btn btn-sm" disabled={avatar.isPending}
                                  onClick={() => avatar.mutate({ id: user.data!.id, file: null }, { onSuccess: () => setAvatarStamp(Date.now()) })}>
                                  {a('user.avatarRemove')}
                                </button>
                              )}
                            </div>
                            <small className="muted">{a('user.avatarHint')}</small>
                            {avatar.isError && <span className="form-error" role="alert">{fieldErrors(avatar.error).avatar ?? avatar.error.message}</span>}
                          </div>
                          {user.data.lastLogin && (
                            <span className="muted small acc-last-login">{a('user.lastLogin', { when: new Date(user.data.lastLogin).toLocaleString() })}</span>
                          )}
                        </div>
                      )}
                      <div className="form-grid">
                        <label className="field">
                          <span>{a('user.username')}</span>
                          <input className="input mono" required disabled={!creating} autoComplete="off" value={draft.username}
                            onChange={(e) => set({ username: e.target.value })} aria-invalid={!!errors.username} />
                          {creating && <small className="muted">{a('user.usernameHint')}</small>}
                          {errors.username && <span className="form-error">{errors.username}</span>}
                        </label>
                        <label className="field">
                          <span>{a('user.email')}</span>
                          <input className="input" type="email" value={draft.email} onChange={(e) => set({ email: e.target.value })} aria-invalid={!!errors.email} />
                          {errors.email && <span className="form-error">{errors.email}</span>}
                        </label>
                        <label className="field">
                          <span>{a('user.firstname')}</span>
                          <input className="input" value={draft.firstname} onChange={(e) => set({ firstname: e.target.value })} />
                        </label>
                        <label className="field">
                          <span>{a('user.lastname')}</span>
                          <input className="input" value={draft.lastname} onChange={(e) => set({ lastname: e.target.value })} />
                        </label>
                        <label className="field">
                          <span>{a('user.language')}</span>
                          <LocaleSelect label={a('user.language')} value={draft.language} locales={meta.uiLanguages}
                            names={LANGUAGE_NAMES} onChange={(l) => set({ language: l })} />
                        </label>
                        <fieldset className="field acc-langs">
                          <legend>{a('user.contentLanguages')}</legend>
                          <div className="row">
                            {bootstrap.locales.map((l) => (
                              <label key={l} className="check">
                                <input type="checkbox" checked={draft.contentLanguages.includes(l)}
                                  onChange={(e) => set({ contentLanguages: e.target.checked ? [...draft.contentLanguages, l] : draft.contentLanguages.filter((x) => x !== l) })} />
                                {l.toUpperCase()}
                              </label>
                            ))}
                          </div>
                          <small className="muted">{a('user.contentLanguagesHint')}</small>
                          {errors.contentLanguages && <span className="form-error">{errors.contentLanguages}</span>}
                        </fieldset>
                        <label className="field">
                          <span>{a('user.password')}</span>
                          <input className="input" type="password" autoComplete="new-password" value={draft.password}
                            onChange={(e) => set({ password: e.target.value })} aria-invalid={!!errors.password} />
                          {!creating && <small className="muted">{a('user.passwordHint')}</small>}
                          {errors.password && <span className="form-error">{errors.password}</span>}
                        </label>
                      </div>
                      {creating && (
                        <label className="check">
                          <input type="checkbox" checked={draft.invite && !!draft.email} disabled={!draft.email}
                            onChange={(e) => set({ invite: e.target.checked })} />
                          {draft.email ? a('user.invite') : a('user.inviteNoMail')}
                        </label>
                      )}
                      <label className="check">
                        <input type="checkbox" checked={draft.active} disabled={me} onChange={(e) => set({ active: e.target.checked })} />
                        {a('user.isActive')}
                      </label>
                      <label className="check" title={meta.actor.admin ? undefined : a('user.adminOnly')}>
                        <input type="checkbox" checked={draft.admin} disabled={!meta.actor.admin || me} onChange={(e) => set({ admin: e.target.checked })} />
                        {a('user.isAdmin')}
                      </label>
                      <label className="check">
                        <input type="checkbox" checked={draft.twoFactorRequired} onChange={(e) => set({ twoFactorRequired: e.target.checked })} />
                        {a('user.require2fa')}
                      </label>
                      {user.data?.twoFactor && (
                        <div>
                          <button type="button" className="btn btn-sm" disabled={reset2fa.isPending}
                            onClick={() => reset2fa.mutate(user.data!.id, { onSuccess: () => setNotice(a('user.reset2faDone')) })}>
                            <Icon name="shield" size={14} /> {a('user.reset2fa')}
                          </button>
                        </div>
                      )}
                    </div>
                  )}
                  {tab === 'roles' && (
                    <div className="stack">
                      <p className="muted">{a('user.rolesHint')}</p>
                      {meta.roles.length === 0 && <p className="state">{a('user.noRoles')}</p>}
                      <div className="checklist-items columns-2">
                        {meta.roles.map((r) => (
                          <label key={r.id} className="check">
                            <input type="checkbox" checked={draft.roles.includes(r.id)}
                              onChange={(e) => set({ roles: e.target.checked ? [...draft.roles, r.id] : draft.roles.filter((x) => x !== r.id) })} />
                            <Icon name="roles" size={14} /> {r.name}
                          </label>
                        ))}
                      </div>
                    </div>
                  )}
                  {tab === 'permissions' && <PermissionList state={draft.state} meta={meta} onChange={(state) => set({ state })} />}
                  {tab === 'workspaces' && <WorkspacesEditor state={draft.state} meta={meta} errors={errors} onChange={(state) => set({ state })} />}
                  {tab === 'allowed' && <AllowedEditor state={draft.state} meta={meta} onChange={(state) => set({ state })} />}
                  {tab === 'effective' && (effective.data ? <EffectiveView effective={effective.data} meta={meta} name={name} /> : <p className="muted">{a('common.loading')}</p>)}
                  {tab === 'history' && <AuditList entries={audit.data} />}
                </div>
              </>
            )}
            {save.isError && <div className="form-error" role="alert">{save.error.message}</div>}
            <div className="dialog-actions">
              {!creating && !me && (
                <button type="button" className="btn btn-danger acc-left" onClick={() => setConfirmDelete(true)}>{a('user.delete')}</button>
              )}
              <button type="button" className="btn" onClick={onClose}>{a('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={save.isPending}>
                {save.isPending ? a('common.saving') : a('common.save')}
              </button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
      <Confirm open={confirmDelete} danger title={a('user.delete')} body={a('user.deleteConfirm', { name })} action={a('common.delete')}
        busy={remove.isPending} onClose={() => setConfirmDelete(false)}
        onConfirm={() => remove.mutate(id!, { onSuccess: () => { setConfirmDelete(false); onClose(); } })} />
    </Dialog.Root>
  );
}
