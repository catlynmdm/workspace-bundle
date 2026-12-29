import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { Icon } from '../layout/icons';
import { AuthError } from './AuthLayout';
import { authCall, requestedPath } from './api';

export const errorKey = (error: string | undefined): MessageKey => {
  const known = ['invalid_credentials', 'too_many_attempts', 'csrf', 'no_access', 'invalid_code'];
  return `auth.error.${error && known.includes(error) ? error : 'generic'}` as MessageKey;
};

export function LoginPage() {
  const { t, uiLocale } = useI18n();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(false);
  const [show, setShow] = useState(false);
  const [demoNote, setDemoNote] = useState(false);
  const demoUrl = bootstrap.ssoButtons?.find((b) => b.demo)?.url;
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    signIn(username, password);
  };

  const signIn = async (username: string, password: string) => {
    setBusy(true);
    setError(null);
    const redirect = requestedPath();
    const { status, body } = await authCall('/auth/login', { body: { username, password, remember, redirect } });
    if (status === 200 && body.twoFactor) {
      window.location.assign(`${bootstrap.basePath}/login/2fa${redirect ? `?redirect=${encodeURIComponent(redirect)}` : ''}`);
      return;
    }
    if (status === 200 && body.redirect) {
      window.location.assign(body.redirect);
      return;
    }
    setBusy(false);
    setPassword('');
    setError(t(errorKey(body.error)));
  };

  return (
    <>
      <h1 className="auth-title">{t('auth.welcome')}</h1>
      <p className="auth-intro">{t('auth.signInIntro')}</p>
      <AuthError message={error} />
      {bootstrap.demoLogin && (
        <div className="auth-demo">
          <div className="auth-demo-text">
            <strong>{t('auth.demo.title')}</strong>
            <span>
              {t('auth.username')}: <code>{bootstrap.demoLogin.username}</code>
            </span>
            <span>
              {t('auth.password')}: <code>{bootstrap.demoLogin.password}</code>
            </span>
          </div>
          {/* one click: the form is filled in, so the visitor sees what is used, and signed in */}
          <button
            type="button"
            className="btn btn-primary auth-demo-go"
            disabled={busy}
            onClick={() => {
              const { username: u, password: p } = bootstrap.demoLogin!;
              setUsername(u);
              setPassword(p);
              signIn(u, p);
            }}
          >
            {t('auth.demo.signIn')}
          </button>
        </div>
      )}
      <form onSubmit={submit} noValidate>
        <label className="auth-field">
          <span>{t('auth.username')}</span>
          <span className="auth-input">
            <Icon name="user" size={16} />
            <input
              name="username"
              autoComplete="username"
              autoFocus
              required
              value={username}
              onChange={(e) => setUsername(e.target.value)}
            />
          </span>
        </label>
        <div className="auth-field">
          <div className="auth-field-row">
            <label htmlFor="login-password">{t('auth.password')}</label>
            <Link to="/login/forgot">{t('auth.forgot')}</Link>
          </div>
          <span className="auth-input">
            <Icon name="lock" size={16} />
            <input
              id="login-password"
              name="password"
              type={show ? 'text' : 'password'}
              autoComplete="current-password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
            />
            <button
              type="button"
              className="auth-eye"
              aria-label={t(show ? 'auth.hidePassword' : 'auth.showPassword')}
              aria-pressed={show}
              onClick={() => setShow(!show)}
            >
              <Icon name={show ? 'eyeOff' : 'eye'} size={16} />
            </button>
          </span>
        </div>
        <label className="auth-check">
          <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
          {t('auth.remember')}
        </label>
        <button className="btn btn-primary btn-block" type="submit" disabled={busy}>
          {busy ? t('auth.signingIn') : t('auth.signIn')}
        </button>
      </form>
      {!!bootstrap.ssoButtons?.length && (
        <div className="auth-sso">
          <div className="auth-or">
            <span>{t('auth.or')}</span>
          </div>
          {bootstrap.ssoButtons.map((b) => b.demo ? (
            <button key={b.label} type="button" className="btn btn-block" aria-expanded={demoNote} onClick={() => setDemoNote(true)}>
              {b.icon &&
                (b.icon.includes('/iconoir/') ? (
                  <span className="auth-sso-icon" style={{ maskImage: `url("${b.icon}")`, WebkitMaskImage: `url("${b.icon}")` }} />
                ) : (
                  <img src={b.icon} alt="" width={18} height={18} />
                ))}
              {b.labels?.[uiLocale] ?? b.label}
            </button>
          ) : (
            <a key={b.url} className="btn btn-block" href={b.url}>
              {b.icon && <img src={b.icon} alt="" width={18} height={18} />}
              {b.label}
            </a>
          ))}
          {demoNote && (
            <div className="auth-showcase" role="status">
              <strong>{t('demo.sso.title')}</strong>
              <p>{t('demo.sso.text')}</p>
              {demoUrl && <a className="btn btn-primary btn-sm" href={demoUrl} target="_blank" rel="noreferrer">{t('demo.request')}</a>}
            </div>
          )}
        </div>
      )}
    </>
  );
}
