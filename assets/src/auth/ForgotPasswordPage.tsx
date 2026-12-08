import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { AuthError } from './AuthLayout';
import { authCall } from './api';
import { errorKey } from './LoginPage';

export function ForgotPasswordPage() {
  const { t } = useI18n();
  const [username, setUsername] = useState('');
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const { status, body } = await authCall('/auth/forgot', { body: { username } });
    setBusy(false);
    if (status === 200) setSent(true);
    else setError(t(errorKey(body.error)));
  };

  return (
    <>
      <h1>{t('auth.forgotTitle')}</h1>
      {sent ? (
        <div className="auth-note" role="status">
          <Icon name="info" size={16} />
          <span>{t('auth.forgotSent')}</span>
        </div>
      ) : (
        <>
          <p className="auth-intro">{t('auth.forgotIntro')}</p>
          <AuthError message={error} />
          <form onSubmit={submit} noValidate>
            <label className="auth-field">
              <span>{t('auth.username')}</span>
              <span className="auth-input">
                <Icon name="user" size={16} />
                <input autoComplete="username" autoFocus value={username} onChange={(e) => setUsername(e.target.value)} />
              </span>
            </label>
            <button className="btn btn-primary btn-block" type="submit" disabled={busy || !username}>
              {t('auth.sendLink')}
            </button>
          </form>
        </>
      )}
      <Link className="auth-back" to="/login">
        {t('auth.backToSignIn')}
      </Link>
    </>
  );
}
