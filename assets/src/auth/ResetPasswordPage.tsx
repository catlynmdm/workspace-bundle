import { useEffect, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { AuthError } from './AuthLayout';
import { authCall } from './api';
import { errorKey } from './LoginPage';
import { PasswordRules, brokenRules } from './PasswordRules';

export function ResetPasswordPage() {
  const { t } = useI18n();
  const { token = '' } = useParams();
  const [valid, setValid] = useState<boolean | null>(null);
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    authCall(`/auth/reset/${encodeURIComponent(token)}`).then(({ body }) => setValid(!!body.valid));
  }, [token]);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (password !== confirm) {
      setError(t('auth.mismatch'));
      return;
    }
    setBusy(true);
    setError(null);
    const { status, body } = await authCall('/auth/reset', { body: { token, password } });
    setBusy(false);
    if (status === 200) setDone(true);
    else if (body.error === 'invalid_token') setValid(false);
    else if (body.error !== 'policy') setError(t(errorKey(body.error)));
  };

  let content;
  if (valid === null) {
    content = <p className="auth-intro">{t('list.loading')}</p>;
  } else if (done) {
    content = (
      <div className="auth-note" role="status">
        <Icon name="check" size={16} />
        <span>{t('auth.resetDone')}</span>
      </div>
    );
  } else if (!valid) {
    content = (
      <>
        <AuthError message={t('auth.resetInvalid')} />
        <Link className="btn btn-block" to="/login/forgot">
          {t('auth.requestNew')}
        </Link>
      </>
    );
  } else {
    content = (
      <>
        <AuthError message={error} />
        <form onSubmit={submit} noValidate>
          <label className="auth-field">
            <span>{t('auth.newPassword')}</span>
            <span className="auth-input">
              <Icon name="lock" size={16} />
              <input type="password" autoComplete="new-password" autoFocus value={password} onChange={(e) => setPassword(e.target.value)} />
            </span>
          </label>
          <PasswordRules password={password} />
          <label className="auth-field">
            <span>{t('auth.confirmPassword')}</span>
            <span className="auth-input">
              <Icon name="lock" size={16} />
              <input type="password" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} />
            </span>
          </label>
          <button className="btn btn-primary btn-block" type="submit" disabled={busy || brokenRules(password).length > 0 || !confirm}>
            {t('auth.savePassword')}
          </button>
        </form>
      </>
    );
  }

  return (
    <>
      <h1>{t('auth.resetTitle')}</h1>
      {content}
      <Link className="auth-back" to="/login">
        {t('auth.backToSignIn')}
      </Link>
    </>
  );
}
