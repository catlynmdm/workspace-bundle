import { useState, type FormEvent } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { bootstrap } from '../bootstrap';
import { api, ApiError } from '../api/client';
import { useI18n } from '../i18n';
import { PasswordRules, brokenRules } from '../auth/PasswordRules';
import { Icon } from './icons';

export function ProfileDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { t } = useI18n();
  const u = bootstrap.user;
  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{t('user.profile')}</Dialog.Title>
          <dl className="profile">
            <dt>{t('auth.username')}</dt>
            <dd>{u.name}</dd>
            {u.displayName !== u.name && (
              <>
                <dt>Name</dt>
                <dd>{u.displayName}</dd>
              </>
            )}
            {u.email && (
              <>
                <dt>E-mail</dt>
                <dd>{u.email}</dd>
              </>
            )}
            <dt>{t('auth.language')}</dt>
            <dd>{u.language.toUpperCase()}</dd>
          </dl>
          <p className="profile-2fa">
            <Icon name="shield" size={16} />
            {t(u.twoFactor ? 'user.twoFactorOn' : 'user.twoFactorOff')}
          </p>
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>
              {t('common.close')}
            </button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

export function PasswordDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { t } = useI18n();
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  const close = () => {
    setCurrent('');
    setPassword('');
    setConfirm('');
    setError(null);
    setDone(false);
    onClose();
  };

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (password !== confirm) {
      setError(t('auth.mismatch'));
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await api('/auth/password', { method: 'POST', body: JSON.stringify({ current, password }) });
      setDone(true);
    } catch (err) {
      const code = err instanceof ApiError ? (err.body as { error?: string } | undefined)?.error : undefined;
      setError(t(code === 'wrong_password' ? 'pw.wrong' : 'auth.error.generic'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && close()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{t('user.password')}</Dialog.Title>
          {done ? (
            <>
              <p role="status">{t('pw.saved')}</p>
              <div className="dialog-actions">
                <button type="button" className="btn btn-primary" onClick={close}>
                  {t('common.close')}
                </button>
              </div>
            </>
          ) : (
            <form className="stack" onSubmit={submit}>
              <label className="field">
                <span>{t('pw.current')}</span>
                <input className="input" type="password" autoComplete="current-password" value={current} onChange={(e) => setCurrent(e.target.value)} />
              </label>
              <label className="field">
                <span>{t('auth.newPassword')}</span>
                <input className="input" type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
              </label>
              <PasswordRules password={password} username={bootstrap.user.name} />
              <label className="field">
                <span>{t('auth.confirmPassword')}</span>
                <input className="input" type="password" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} />
              </label>
              {error && <div className="form-error">{error}</div>}
              <div className="dialog-actions">
                <button type="button" className="btn" onClick={close}>
                  {t('common.cancel')}
                </button>
                <button
                  type="submit"
                  className="btn btn-primary"
                  disabled={busy || !current || !confirm || brokenRules(password, bootstrap.user.name).length > 0}
                >
                  {t('auth.savePassword')}
                </button>
              </div>
            </form>
          )}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
