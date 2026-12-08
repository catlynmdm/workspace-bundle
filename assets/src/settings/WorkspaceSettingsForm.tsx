import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { fieldErrors, useToast } from '../access/ui';
import { ErrorState } from '../components/States';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { useResetSettings, useSaveSettings, useWorkspaceSettings, type WorkspaceSettingValues } from './api';

export type SettingsTab = 'general' | 'security' | 'assets' | 'search';
type Key = keyof WorkspaceSettingValues;

const KEYS: Record<SettingsTab, Key[]> = {
  general: ['title', 'default_page_size'],
  security: ['session_timeout', 'reset_token_ttl', 'password_policy'],
  assets: ['upload_folder', 'max_upload_mb'],
  search: ['global_search'],
};

/** One tab of the runtime settings: the bundle config is the default, a change is stored over it. */
export function WorkspaceSettingsForm({ tab }: { tab: SettingsTab }) {
  const { t } = useI18n();
  const query = useWorkspaceSettings();
  const save = useSaveSettings();
  const reset = useResetSettings();
  const toast = useToast();
  const [draft, setDraft] = useState<WorkspaceSettingValues | null>(null);
  useEffect(() => { if (query.data) setDraft(query.data.values); }, [query.data]);

  if (query.isError) return <ErrorState message={query.error.message} onRetry={() => query.refetch()} />;
  if (!query.data || !draft) return <p className="state">{t('list.loading')}</p>;
  const { defaults, changed, basePath } = query.data;
  const keys = KEYS[tab];
  const errors = fieldErrors(save.error);
  const dirty = keys.some((k) => JSON.stringify(draft[k]) !== JSON.stringify(query.data.values[k]));
  const set = <K extends Key>(k: K, v: WorkspaceSettingValues[K]) => setDraft({ ...draft, [k]: v });

  const submit = (e: FormEvent) => {
    e.preventDefault();
    save.mutate(Object.fromEntries(keys.map((k) => [k, draft[k]])), { onSuccess: () => toast.show(t('settings.ws.saved')) });
  };
  const useDefault = (k: Key) => reset.mutate([k], { onSuccess: (s) => setDraft({ ...draft, [k]: s.values[k] }) });

  /** A labelled setting with its default and a way back to it. */
  const row = (k: Key, label: MessageKey, input: ReactNode, hint?: MessageKey, shown?: string) => (
    <div className="ws-setting" key={k}>
      <div className="ws-setting-head">
        <span className="ws-setting-label" id={`ws-${k}`}>{t(label)}</span>
        {changed.includes(k) && <span className="tag tag-xs">{t('settings.ws.changed')}</span>}
      </div>
      {input}
      {hint && <small className="muted">{t(hint)}</small>}
      {changed.includes(k) && (
        <small className="muted">
          {t('settings.ws.default', { value: shown ?? String(defaults[k]) })}{' '}
          <button type="button" className="link-btn" disabled={reset.isPending} onClick={() => useDefault(k)}>{t('settings.ws.reset')}</button>
        </small>
      )}
      {errors[k] && <span className="form-error" role="alert">{errors[k]}</span>}
    </div>
  );
  const num = (k: 'default_page_size' | 'session_timeout' | 'reset_token_ttl' | 'max_upload_mb') => (
    <input className="input ws-num" type="number" aria-labelledby={`ws-${k}`} value={draft[k]} aria-invalid={!!errors[k]}
      onChange={(e) => set(k, e.target.value === '' ? (0 as never) : Number(e.target.value))} />
  );
  const policy = draft.password_policy;
  const search = draft.global_search;

  return (
    <form className="card-block ws-form" onSubmit={submit}>
      <p className="muted small">{t('settings.ws.fromConfig')}</p>
      {tab === 'general' && (
        <>
          {row('title', 'settings.ws.title', <input className="input" aria-labelledby="ws-title" value={draft.title} aria-invalid={!!errors.title} onChange={(e) => set('title', e.target.value)} />, 'settings.ws.titleHint')}
          {row('default_page_size', 'settings.ws.default_page_size', num('default_page_size'))}
          <div className="ws-setting">
            <span className="ws-setting-label">{t('settings.ws.basePath')}</span>
            <code className="ws-readonly">{basePath}</code>
            <small className="muted">{t('settings.ws.basePathHint')}</small>
          </div>
        </>
      )}
      {tab === 'security' && (
        <>
          {row('session_timeout', 'settings.ws.session_timeout', num('session_timeout'), 'settings.ws.session_timeoutHint')}
          {row('reset_token_ttl', 'settings.ws.reset_token_ttl', num('reset_token_ttl'))}
          {row('password_policy', 'settings.ws.password_policy', (
            <div className="ws-group" role="group" aria-labelledby="ws-password_policy">
              <label className="inline">
                {t('settings.ws.minLength')}
                <input className="input ws-num" type="number" value={policy.min_length} onChange={(e) => set('password_policy', { ...policy, min_length: Number(e.target.value) })} />
              </label>
              {(['uppercase', 'lowercase', 'digit', 'symbol'] as const).map((r) => (
                <label key={r} className="check">
                  <input type="checkbox" checked={policy[r]} onChange={(e) => set('password_policy', { ...policy, [r]: e.target.checked })} />
                  {t(`settings.ws.${r}`)}
                </label>
              ))}
            </div>
          ), undefined, describePolicy(defaults.password_policy))}
          <p className="muted small">{t('settings.ws.twoFactorNote')}</p>
        </>
      )}
      {tab === 'assets' && (
        <>
          {row('upload_folder', 'settings.ws.upload_folder', <input className="input mono" aria-labelledby="ws-upload_folder" value={draft.upload_folder} aria-invalid={!!errors.upload_folder} onChange={(e) => set('upload_folder', e.target.value)} />)}
          {row('max_upload_mb', 'settings.ws.max_upload_mb', num('max_upload_mb'))}
        </>
      )}
      {tab === 'search' && row('global_search', 'settings.ws.global_search', (
        <div className="ws-group" role="group" aria-labelledby="ws-global_search">
          <label className="check"><input type="checkbox" checked={search.assets} onChange={(e) => set('global_search', { ...search, assets: e.target.checked })} /> {t('settings.ws.searchAssets')}</label>
          <label className="check"><input type="checkbox" checked={search.documents} onChange={(e) => set('global_search', { ...search, documents: e.target.checked })} /> {t('settings.ws.searchDocuments')}</label>
          <label className="inline">
            {t('settings.ws.perGroup')}
            <input className="input ws-num" type="number" value={search.per_group} onChange={(e) => set('global_search', { ...search, per_group: Number(e.target.value) })} />
          </label>
        </div>
      ), undefined, describeSearch(defaults.global_search))}
      <div className="ws-actions">
        {keys.some((k) => changed.includes(k)) && (
          <button type="button" className="btn" disabled={reset.isPending}
            onClick={() => reset.mutate(keys, { onSuccess: (s) => { setDraft(s.values); toast.show(t('settings.ws.resetDone')); } })}>
            {t('settings.ws.resetAll')}
          </button>
        )}
        <span className="grow" />
        <button type="button" className="btn" disabled={!dirty} onClick={() => setDraft(query.data.values)}>{t('settings.discard')}</button>
        <button type="submit" className="btn btn-primary" disabled={!dirty || save.isPending}>{t('settings.ws.save')}</button>
      </div>
      {toast.node}
    </form>
  );
}

const describePolicy = (p: WorkspaceSettingValues['password_policy']) =>
  [`${p.min_length}+`, p.uppercase && 'A-Z', p.lowercase && 'a-z', p.digit && '0-9', p.symbol && '#'].filter(Boolean).join(', ');
const describeSearch = (s: WorkspaceSettingValues['global_search']) =>
  [s.assets && 'assets', s.documents && 'documents', `${s.per_group}`].filter(Boolean).join(', ');
