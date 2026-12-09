import { Icon } from '../layout/icons';
import { useEffect, useState } from 'react';
import { useChannels, useSaveChannels } from '../api/hooks';
import type { Channel } from '../api/types';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { LocaleLabel } from '../components/Flag';

type Row = Omit<Channel, 'activeLocales'>;

/** Output channels used by completeness rules and the channel switch. */
export function ChannelsCard() {
  const { t } = useI18n();
  const query = useChannels();
  const save = useSaveChannels();
  const [rows, setRows] = useState<Row[]>([]);
  const original = JSON.stringify((query.data ?? []).map(({ activeLocales: _a, ...r }) => r));
  useEffect(() => setRows(JSON.parse(original)), [original]);

  const set = (i: number, patch: Partial<Row>) => setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));
  const dirty = JSON.stringify(rows) !== original;

  return (
    <section className="card-block">
      <div className="title-row">
        <h2>{t('channels.title')}</h2>
        <span className="grow" />
        <button type="button" className="btn" disabled={!dirty} onClick={() => setRows(JSON.parse(original))}>
          {t('settings.discard')}
        </button>
        <button type="button" className="btn btn-primary" disabled={!dirty || save.isPending} onClick={() => save.mutate(rows)}>
          {t('common.save')}
        </button>
      </div>
      <p className="muted">{t('channels.hint')}</p>
      {save.isError && <div className="form-error">{save.error.message}</div>}
      <div className="table-scroll">
        <table className="cfg-table">
          <thead>
            <tr>
              <th>{t('channels.code')}</th>
              <th>{t('channels.name')}</th>
              <th>{t('channels.locales')}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {rows.map((r, i) => (
              <tr key={i}>
                <td>
                  <input className="input mono" value={r.code} aria-label={t('channels.code')} onChange={(e) => set(i, { code: e.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, '') })} />
                </td>
                <td>
                  <input className="input" value={r.name} aria-label={t('channels.name')} onChange={(e) => set(i, { name: e.target.value })} />
                </td>
                <td>
                  <span className="inline wrap">
                    {bootstrap.locales.map((l) => (
                      <label key={l} className="check check-inline">
                        <input
                          type="checkbox"
                          checked={r.locales.includes(l)}
                          onChange={() => set(i, { locales: r.locales.includes(l) ? r.locales.filter((x) => x !== l) : [...r.locales, l] })}
                        />
                        <LocaleLabel locale={l} />
                      </label>
                    ))}
                    {!r.locales.length && <span className="muted small">{t('channels.allLocales')}</span>}
                  </span>
                </td>
                <td>
                  <button type="button" className="icon-btn icon-danger" disabled={rows.length < 2} aria-label={t('settings.remove', { name: r.name })} onClick={() => setRows(rows.filter((_, j) => j !== i))}>
                    ×
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <button type="button" className="btn btn-sm" onClick={() => setRows([...rows, { code: `channel${rows.length + 1}`, name: '', icon: null, locales: [] }])}>
        <Icon name="plus" size={14} /> {t('channels.add')}
      </button>
    </section>
  );
}
