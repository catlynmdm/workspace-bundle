import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { AuthError } from './AuthLayout';
import { requestedPath, verifyCode } from './api';
import { errorKey } from './LoginPage';

export function TwoFactorPage() {
  const { t } = useI18n();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const { status, body } = await verifyCode(code, requestedPath());
    if (status === 200 && body.redirect) {
      window.location.assign(body.redirect);
      return;
    }
    if (status === 429 || (status === 401 && body.error !== 'invalid_code')) {
      // too many wrong codes, or the half-finished sign-in expired: start over
      window.location.assign(`${bootstrap.basePath}/login`);
      return;
    }
    setBusy(false);
    setCode('');
    setError(t(errorKey(body.error)));
  };

  return (
    <>
      <h1>{t('auth.twoFactorTitle')}</h1>
      <p className="auth-intro">{t('auth.twoFactorIntro')}</p>
      <AuthError message={error} />
      <form onSubmit={submit} noValidate>
        <label className="auth-field">
          <span>{t('auth.code')}</span>
          <span className="auth-input">
            <Icon name="shield" size={16} />
            <input
              className="auth-code"
              inputMode="numeric"
              autoComplete="one-time-code"
              pattern="[0-9]*"
              maxLength={6}
              autoFocus
              value={code}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
            />
          </span>
        </label>
        <button className="btn btn-primary btn-block" type="submit" disabled={busy || code.length !== 6}>
          {t('auth.verify')}
        </button>
      </form>
      <Link className="auth-back" to="/login" reloadDocument>
        {t('auth.backToSignIn')}
      </Link>
    </>
  );
}
