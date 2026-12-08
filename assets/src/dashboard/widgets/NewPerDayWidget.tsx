import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import type { WidgetProps } from '../registry';
import { StackedBars, type BarSeries } from '../StackedBars';
import { WidgetState } from './common';

interface Data {
  days: { day: string; values: Record<string, number> }[];
  series: { id: string; label: string | null }[];
  field: { name: string; title: string } | null;
  capped: boolean;
  total: number;
}

// validated categorical order (light surface); "other" and "none" stay neutral
const PALETTE = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'];
const NEUTRAL: Record<string, string> = { other: '#94a3b8', none: '#cbd5e1' };

export function NewPerDayWidget({ widget, locale, channel, onOptionsChange }: WidgetProps) {
  const i18n = useI18n();
  const { t, number, uiLocale } = i18n;
  const query = useWidgetData<Data>(widget, locale, channel);
  const view = widget.options.view === 'table' ? 'table' : 'chart';
  const short = new Intl.DateTimeFormat(uiLocale, { day: 'numeric', month: 'short' });
  const long = new Intl.DateTimeFormat(uiLocale, { weekday: 'short', day: 'numeric', month: 'long' });
  const asDate = (day: string) => new Date(`${day}T00:00:00`);

  return (
    <WidgetState query={query}>
      {(data) => {
        let slot = 0;
        // without a category field everything lands in "none", shown as one plain series
        const series: BarSeries[] = data.series.map((s) =>
          !data.field
            ? { id: s.id, label: t('dashboard.newPerDay.all'), color: PALETTE[0] }
            : {
                id: s.id,
                label: s.label ?? t(s.id === 'none' ? 'dashboard.newPerDay.none' : 'dashboard.newPerDay.other'),
                color: NEUTRAL[s.id] ?? PALETTE[slot++ % PALETTE.length],
              },
        );
        const bars = data.days.map((d) => ({
          key: d.day,
          label: short.format(asDate(d.day)),
          title: long.format(asDate(d.day)),
          values: d.values,
        }));

        return (
          <>
            <div className="widget-tools">
              <span className="muted">
                {t('dashboard.newPerDay.summary', { count: number(data.total) })}
                {data.field && ` · ${t('dashboard.newPerDay.by', { field: data.field.title })}`}
                {data.capped && ` · ${t('dashboard.newPerDay.capped')}`}
              </span>
              <span className="grow" />
              <div className="segmented" role="group" aria-label={t('dashboard.newPerDay.view')}>
                {(['chart', 'table'] as const).map((v) => (
                  <button key={v} type="button" className={view === v ? 'is-on' : undefined} aria-pressed={view === v} onClick={() => onOptionsChange({ ...widget.options, view: v })}>
                    {t(`dashboard.view.${v}`)}
                  </button>
                ))}
              </div>
            </div>
            {view === 'chart' ? (
              <StackedBars data={bars} series={series} ariaLabel={t('dashboard.newPerDay.chartLabel', { count: data.total })} />
            ) : (
              <div className="widget-table">
                <table>
                  <thead>
                    <tr>
                      <th>{t('dashboard.newPerDay.day')}</th>
                      {series.map((s) => (
                        <th key={s.id} className="num">{s.label}</th>
                      ))}
                      <th className="num">Σ</th>
                    </tr>
                  </thead>
                  <tbody>
                    {[...bars].reverse().map((b) => {
                      const sum = series.reduce((n, s) => n + (b.values[s.id] ?? 0), 0);
                      return (
                        <tr key={b.key} className={sum ? undefined : 'muted'}>
                          <td>{b.title}</td>
                          {series.map((s) => (
                            <td key={s.id} className="num">{number(b.values[s.id] ?? 0)}</td>
                          ))}
                          <td className="num"><b>{number(sum)}</b></td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </>
        );
      }}
    </WidgetState>
  );
}
