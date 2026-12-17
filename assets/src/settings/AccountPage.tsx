import { useEffect, useState, type FormEvent } from 'react';
import { bootstrap } from '../bootstrap';
import { savePreference } from '../api/hooks';
import { ErrorState } from '../components/States';
import { PasswordDialog } from '../layout/AccountDialogs';
import { Icon } from '../layout/icons';
import { Confirm, fieldErrors, useToast } from '../access/ui';
import { useI18n, LANGUAGE_NAMES } from '../i18n';
import { useAccount, useAccountWrite, useTwoFactorSetup, type Account } from './api';
import './settings.css';

/** The signed-in user's own account: profile, password, two-factor sign-in, preferences. */
export function AccountPage() {
  const { t } = useI18n();
  const account = useAccount();
  const toast = useToast();

  if (account.isError) return <ErrorState message={account.error.message} onRetry={() => account.refetch()} />;
  return (
    <div className="page">
      <div className="page-head">
        <div>
          <h1>{t('account.title')}</h1>
          <p className="muted">{t('account.subtitle')}</p>
        </div>
      </div>
      {!account.data ? (
        <p className="state">{t('list.loading')}</p>
      ) : (
        <div className="acct">
          <ProfileCard account={account.data} notify={toast.show} />
          <PasswordCard />
          <TwoFactorCard account={account.data} notify={toast.show} />
          <PreferencesCard notify={toast.show} />
        </div>
      )}
      {toast.node}
    </div>
  );
}

type Notify = (message: string) => void;

function ProfileCard({ account, notify }: { account: Account; notify: Notify }) {
  const { t } = useI18n();
  const write = useAccountWrite();
  const pick = (a: Account) => ({ firstname: a.firstname, lastname: a.lastname, email: a.email, language: a.language });
  const [draft, setDraft] = useState(pick(account));
  useEffect(() => setDraft(pick(account)), [account]);
  const errors = fieldErrors(write.error);
  const dirty = JSON.stringify(draft) !== JSON.stringify(pick(account));

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const languageChanged = draft.language !== account.language;
    write.mutate({ path: '', method: 'PUT', body: draft }, {
      onSuccess: async () => {
        if (!languageChanged) return notify(t('account.saved'));
        // the interface language comes with the page, so it needs a reload
        await savePreference('uiLanguage', draft.language).catch(() => undefined);
        window.location.reload();
      },
    });
  };
  const field = (k: 'firstname' | 'lastname' | 'email', type = 'text') => (
    <label className="field">
      <span>{t(`account.${k}`)}</span>
      <input className="input" type={type} value={draft[k]} aria-invalid={!!errors[k]} onChange={(e) => setDraft({ ...draft, [k]: e.target.value })} />
      {errors[k] && <span className="form-error" role="alert">{errors[k]}</span>}
    </label>
  );

  return (
    <form className="card-block stack" onSubmit={submit} aria-labelledby="acct-profile">
      <h2 id="acct-profile">{t('account.profile')}</h2>
      <p className="muted small">{t('auth.username')}: <strong>{account.name}</strong></p>
      <div className="acct-grid">
        {field('firstname')}
        {field('lastname')}
        {field('email', 'email')}
        {!bootstrap.languageLocked && (
          <label className="field">
            <span>{t('account.language')}</span>
            <select className="input" value={draft.language} onChange={(e) => setDraft({ ...draft, language: e.target.value })}>
              {bootstrap.uiLanguages.map((l) => (
                <option key={l} value={l}>{LANGUAGE_NAMES[l] ?? l.toUpperCase()}</option>
              ))}
            </select>
            {errors.language && <span className="form-error" role="alert">{errors.language}</span>}
          </label>
        )}
      </div>
      <div className="ws-actions">
        <span className="grow" />
        <button type="button" className="btn" disabled={!dirty} onClick={() => setDraft(pick(account))}>{t('settings.discard')}</button>
        <button type="submit" className="btn btn-primary" disabled={!dirty || write.isPending}>{t('settings.ws.save')}</button>
      </div>
    </form>
  );
}

function PasswordCard() {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  return (
    <section className="card-block stack" aria-labelledby="acct-password">
      <h2 id="acct-password">{t('account.password')}</h2>
      <div className="acct-status">
        <span className="muted grow">{t('account.passwordHint')}</span>
        <button type="button" className="btn" onClick={() => setOpen(true)}>{t('account.changePassword')}</button>
      </div>
      <PasswordDialog open={open} onClose={() => setOpen(false)} />
    </section>
  );
}

function TwoFactorCard({ account, notify }: { account: Account; notify: Notify }) {
  const { t } = useI18n();
  const setup = useTwoFactorSetup();
  const write = useAccountWrite();
  const [code, setCode] = useState('');
  const [turningOff, setTurningOff] = useState(false);
  const [password, setPassword] = useState('');
  const { enabled, required } = account.twoFactor;
  const errors = fieldErrors(write.error);

  const confirm = (e: FormEvent) => {
    e.preventDefault();
    write.mutate({ path: '/2fa', method: 'POST', body: { code } }, {
      onSuccess: () => { setup.reset(); setCode(''); notify(t('account.twoFactorEnabled')); },
    });
  };
  const turnOff = () =>
    write.mutate({ path: '/2fa', method: 'DELETE', body: { password } }, {
      onSuccess: () => { setTurningOff(false); setPassword(''); notify(t('account.twoFactorDisabled')); },
    });

  return (
    <section className="card-block stack" aria-labelledby="acct-2fa">
      <h2 id="acct-2fa">{t('account.twoFactor')}</h2>
      <div className="acct-status">
        <Icon name="shield" size={16} />
        <span className="muted grow">{t(enabled ? 'account.twoFactorOn' : 'account.twoFactorOff')}</span>
        {!enabled && !setup.data && (
          <button type="button" className="btn btn-primary" disabled={setup.isPending} onClick={() => { write.reset(); setup.mutate(); }}>
            {t('account.setUp')}
          </button>
        )}
        {enabled && !required && (
          <button type="button" className="btn" onClick={() => { write.reset(); setTurningOff(true); }}>{t('account.turnOff')}</button>
        )}
      </div>
      {required && <p className="muted small">{t('account.twoFactorRequired')}</p>}
      {setup.isError && <span className="form-error" role="alert">{setup.error.message}</span>}
      {!enabled && setup.data && (
        <form className="acct-2fa" onSubmit={confirm}>
          <img src={setup.data.qr} alt={t('account.scan')} />
          <div className="stack">
            <p>{t('account.scan')}</p>
            <div>
              <small className="muted">{t('account.manualKey')}</small>
              <div><code className="acct-key">{setup.data.secret}</code></div>
            </div>
            <label className="field">
              <span>{t('account.code')}</span>
              <input className="input ws-num" inputMode="numeric" autoComplete="one-time-code" maxLength={8} value={code}
                aria-invalid={!!errors.code} onChange={(e) => setCode(e.target.value)} />
              {errors.code && <span className="form-error" role="alert">{errors.code}</span>}
            </label>
            <div className="ws-actions">
              <span className="grow" />
              <button type="button" className="btn" onClick={() => { setup.reset(); setCode(''); write.reset(); }}>{t('common.cancel')}</button>
              <button type="submit" className="btn btn-primary" disabled={code.trim().length < 6 || write.isPending}>{t('account.confirm')}</button>
            </div>
          </div>
        </form>
      )}
      <Confirm
        open={turningOff}
        title={t('account.turnOffTitle')}
        action={t('account.turnOff')}
        danger
        busy={write.isPending || !password}
        onConfirm={turnOff}
        onClose={() => { setTurningOff(false); setPassword(''); }}
        body={
          <span className="stack">
            <span>{t('account.turnOffBody')}</span>
            <input className="input" type="password" autoComplete="current-password" aria-label={t('account.password')} value={password}
              aria-invalid={!!(errors.password || errors._)} onChange={(e) => setPassword(e.target.value)} />
            {(errors.password || errors._) && <span className="form-error" role="alert">{errors.password || errors._}</span>}
          </span>
        }
      />
    </section>
  );
}

function PreferencesCard({ notify }: { notify: Notify }) {
  const { t } = useI18n();
  const [startPage, setStartPage] = useState(bootstrap.preferences?.startPage === 'dashboard' ? 'dashboard' : 'last');
  const choose = (value: 'last' | 'dashboard') => {
    setStartPage(value);
    savePreference('startPage', value).then(() => notify(t('account.prefSaved')), () => undefined);
  };
  return (
    <section className="card-block stack" aria-labelledby="acct-prefs">
      <h2 id="acct-prefs">{t('account.preferences')}</h2>
      <fieldset className="ws-group">
        <legend className="ws-setting-label">{t('account.startPage')}</legend>
        {(['last', 'dashboard'] as const).map((v) => (
          <label key={v} className="check">
            <input type="radio" name="startPage" checked={startPage === v} onChange={() => choose(v)} />
            {t(v === 'last' ? 'account.startLast' : 'account.startDashboard')}
          </label>
        ))}
      </fieldset>
    </section>
  );
}
