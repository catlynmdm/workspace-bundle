import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import type { WidgetProps } from '../registry';
import { WidgetState } from './common';

interface Data {
  workflows: { name: string; label: string; places: { place: string; label: string; color: string | null; count: number }[] }[];
}

export function WorkflowWidget({ widget, locale, channel }: WidgetProps) {
  const { t, number } = useI18n();
  const query = useWidgetData<Data>(widget, locale, channel);

  return (
    <WidgetState query={query}>
      {(data) =>
        data.workflows.length ? (
          data.workflows.map((wf) => {
            const total = wf.places.reduce((sum, p) => sum + p.count, 0);
            return (
              <div key={wf.name} className="pipe-group">
                {data.workflows.length > 1 && <div className="hbar-title">{wf.label}</div>}
                {total > 0 && (
                  <div className="pipe-bar" aria-hidden>
                    {wf.places.filter((p) => p.count).map((p) => (
                      <span key={p.place} style={{ flexGrow: p.count, background: p.color ?? 'var(--c-neutral)' }} />
                    ))}
                  </div>
                )}
                <ol className="pipe">
                  {wf.places.map((p) => (
                    <li key={p.place}>
                      <span className="pipe-dot" style={{ background: p.color ?? 'var(--c-neutral)' }} aria-hidden />
                      <span className="pipe-label">{p.label}</span>
                      <span className="pipe-value">{number(p.count)}</span>
                      <span className="pipe-share muted">{number(total ? p.count / total : 0, { style: 'percent' })}</span>
                    </li>
                  ))}
                </ol>
              </div>
            );
          })
        ) : (
          <p className="muted">{t('dashboard.workflow.none')}</p>
        )
      }
    </WidgetState>
  );
}
