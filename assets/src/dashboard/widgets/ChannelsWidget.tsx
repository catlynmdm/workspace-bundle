import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import type { WidgetProps } from '../registry';
import { band, type Readiness } from '../readiness';
import { WidgetState } from './common';

/** Channels down, the languages each one publishes across: how complete every object is there. */
export function ChannelsWidget({ widget, locale, channel }: WidgetProps) {
  const { t, number, uiLocale } = useI18n();
  const query = useWidgetData<Readiness>(widget, locale, channel);
  const languages = new Intl.DisplayNames([uiLocale], { type: 'language' });
  const pct = (v: number) => number(v / 100, { style: 'percent' });

  return (
    <WidgetState query={query}>
      {(data) =>
        data.channels.length ? (
          <>
            <ul className="channels">
              {data.channels.map((c) => (
                <li key={c.code}>
                  <div className="channels-top">
                    <span className="channels-name">{c.name}</span>
                    <span className="channels-value">{c.percent !== null ? pct(c.percent) : t('dashboard.channels.noRules')}</span>
                  </div>
                  <div className="channels-cells">
                    {c.locales.map((l) => (
                      <span
                        key={l.locale}
                        className={`channels-cell ${l.percent === null ? 'band-none' : `band-${band(l.percent)}`}`}
                        title={
                          l.percent === null
                            ? `${languages.of(l.locale) ?? l.locale}: ${t('dashboard.channels.noRules')}`
                            : `${languages.of(l.locale) ?? l.locale}: ${t('dashboard.channels.ready', { ready: number(l.ready), total: number(data.total) })}`
                        }
                      >
                        <b>{l.locale.toUpperCase()}</b>
                        {l.percent !== null ? pct(l.percent) : '–'}
                      </span>
                    ))}
                  </div>
                  {c.ready !== null && <div className="muted channels-sub">{t('dashboard.channels.ready', { ready: number(c.ready), total: number(data.total) })}</div>}
                </li>
              ))}
            </ul>
            <p className="muted channels-note">{t('dashboard.channels.note')}</p>
          </>
        ) : (
          <p className="muted">{t('dashboard.channels.none')}</p>
        )
      }
    </WidgetState>
  );
}
