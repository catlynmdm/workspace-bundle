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
            const max = Math.max(1, ...wf.places.map((p) => p.count));
            return (
              <div key={wf.name} className="hbar-group">
                {data.workflows.length > 1 && <div className="hbar-title">{wf.label}</div>}
                <ul className="hbars">
                  {wf.places.map((p) => (
                    <li key={p.place} className="hbar">
                      <span className="hbar-label">{p.label}</span>
                      <span className="hbar-track">
                        <span style={{ width: p.count ? `max(3px, ${(p.count / max) * 100}%)` : 0, background: p.color ?? 'var(--c-neutral)' }} />
                      </span>
                      <span className="hbar-value">{number(p.count)}</span>
                    </li>
                  ))}
                </ul>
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
