import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import type { WidgetProps } from '../registry';
import { WidgetState } from './common';

interface Data {
  sources: { source: 'workspace' | 'admin' | 'api' | 'import' | 'unknown'; count: number }[];
  total: number;
}

export function SourceWidget({ widget, locale, channel }: WidgetProps) {
  const { t, number } = useI18n();
  const query = useWidgetData<Data>(widget, locale, channel);

  return (
    <WidgetState query={query}>
      {(data) =>
        data.total ? (
          <ul className="hbars">
            {data.sources.map((s) => (
              <li key={s.source} className="hbar">
                <span className="hbar-label">{t(`dashboard.source.${s.source}`)}</span>
                <span className="hbar-track">
                  <span style={{ width: `max(3px, ${(s.count / data.total) * 100}%)` }} />
                </span>
                <span className="hbar-value">
                  {number(s.count)} <small className="muted">{number(s.count / data.total, { style: 'percent' })}</small>
                </span>
              </li>
            ))}
          </ul>
        ) : (
          <p className="muted">{t('dashboard.empty')}</p>
        )
      }
    </WidgetState>
  );
}
