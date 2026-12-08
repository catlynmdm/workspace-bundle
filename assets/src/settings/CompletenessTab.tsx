import { useEffect, useMemo, useState } from 'react';
import { useCompletenessRules, useSaveCompletenessRules } from '../api/hooks';
import type { ClassSchema, CompletenessRule } from '../api/types';
import { useI18n } from '../i18n';
import { LocaleSelect } from '../components/Flag';

const ALL = '*';

/** Required fields and weights per channel and locale ("all languages" is the fallback). */
export function CompletenessTab({ schema }: { schema: ClassSchema }) {
  const { t } = useI18n();
  const className = schema.class.name;
  const query = useCompletenessRules(className);
  const save = useSaveCompletenessRules(className);
  const [rules, setRules] = useState<CompletenessRule[]>([]);
  const [channel, setChannel] = useState('');
  const [locale, setLocale] = useState(ALL);
  const [notice, setNotice] = useState<string | null>(null);

  const original = JSON.stringify(query.data?.rules ?? []);
  useEffect(() => setRules(JSON.parse(original)), [original]);
  const channels = query.data?.channels ?? [];
  useEffect(() => {
    if (!channel && channels.length) setChannel(channels[0].code);
  }, [channels, channel]);

  const fields = useMemo(() => Object.values(schema.fields).filter((f) => !f.invisible), [schema.fields]);
  const current = rules.find((r) => r.channel === channel && r.locale === locale);
  const inherited = !current && locale !== ALL ? rules.find((r) => r.channel === channel && r.locale === ALL) : undefined;
  const shown = current ?? inherited;
  const dirty = JSON.stringify(rules) !== original;
  const channelInfo = channels.find((c) => c.code === channel);

  const write = (next: CompletenessRule['fields']) => {
    const others = rules.filter((r) => !(r.channel === channel && r.locale === locale));
    setRules(next.length || locale === ALL ? [...others, { channel, locale, fields: next }] : others);
  };
  const toggle = (name: string) => {
    const list = shown?.fields ?? [];
    write(list.some((f) => f.field === name) ? list.filter((f) => f.field !== name) : [...list, { field: name, weight: 1 }]);
  };
  const weight = (name: string, w: number) => write((shown?.fields ?? []).map((f) => (f.field === name ? { ...f, weight: w } : f)));

  const onSave = async () => {
    const res = await save.mutateAsync(rules.filter((r) => r.fields.length));
    setNotice(res.pending ? t('completeness.pending', { count: res.pending }) : t('completeness.rebuilt', { count: res.rebuilt ?? 0 }));
    window.setTimeout(() => setNotice(null), 4000);
  };

  return (
    <section className="card-block">
      <div className="title-row">
        <h2>{t('completeness.rules')}</h2>
        <span className="grow" />
        {notice && <span className="notice">{notice}</span>}
        <button type="button" className="btn" disabled={!dirty} onClick={() => setRules(JSON.parse(original))}>
          {t('settings.discard')}
        </button>
        <button type="button" className="btn btn-primary" disabled={!dirty || save.isPending} onClick={onSave}>
          {save.isPending ? t('detail.saving') : t('completeness.saveRules')}
        </button>
      </div>
      <p className="muted">{t('completeness.rulesHint')}</p>
      {save.isError && <div className="form-error">{save.error.message}</div>}
      <div className="inline">
        <label className="inline">
          <span className="muted small">{t('app.channel')}</span>
          <select className="input" value={channel} onChange={(e) => setChannel(e.target.value)}>
            {channels.map((c) => (
              <option key={c.code} value={c.code}>
                {c.name}
              </option>
            ))}
          </select>
        </label>
        <label className="inline">
          <span className="muted small">{t('detail.language')}</span>
          <LocaleSelect label={t('detail.language')} value={locale} onChange={setLocale}
            options={[{ value: ALL, label: t('completeness.allLocales') }, ...(channelInfo?.activeLocales ?? []).map((l) => ({
              value: l,
              locale: l,
              label: l.toUpperCase() + (rules.some((r) => r.channel === channel && r.locale === l) ? ' •' : ''),
            }))]} />
        </label>
        {inherited && <span className="muted small">{t('completeness.inherited')}</span>}
        {current && locale !== ALL && (
          <button type="button" className="btn btn-sm" onClick={() => setRules(rules.filter((r) => r !== current))}>
            {t('completeness.useAll')}
          </button>
        )}
      </div>
      <div className="table-scroll">
        <table className="cfg-table">
          <thead>
            <tr>
              <th>{t('completeness.required')}</th>
              <th>{t('settings.field')}</th>
              <th>{t('completeness.weight')}</th>
            </tr>
          </thead>
          <tbody>
            {fields.map((f) => {
              const rule = shown?.fields.find((x) => x.field === f.name);
              return (
                <tr key={f.name} className={rule ? undefined : 'is-muted'}>
                  <td>
                    <input type="checkbox" aria-label={f.title} checked={!!rule} onChange={() => toggle(f.name)} />
                  </td>
                  <td>
                    <strong>{f.title}</strong>
                    {f.localized && <span className="badge badge-locale">i18n</span>}
                    <div className="muted small">
                      {f.name} · {f.type}
                    </div>
                  </td>
                  <td>
                    <select className="input input-sm" aria-label={`${f.title}: ${t('completeness.weight')}`} disabled={!rule} value={rule?.weight ?? 1} onChange={(e) => weight(f.name, Number(e.target.value))}>
                      {[1, 2, 3, 4, 5, 10].map((w) => (
                        <option key={w} value={w}>
                          {w}
                        </option>
                      ))}
                    </select>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </section>
  );
}
