import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import { CompletenessRing } from '../../components/CompletenessRing';
import type { WidgetProps } from '../registry';
import { WidgetState } from './common';

interface Data {
  total: number;
  completeness: { average: number; below: number; threshold: number; channel: string } | null;
  missingImage: { count: number; fieldTitle: string } | null;
  awaitingReview: { count: number; places: { label: string }[] } | null;
}

export function QualityWidget({ widget, locale, channel }: WidgetProps) {
  const { t, number } = useI18n();
  const query = useWidgetData<Data>(widget, locale, channel);

  return (
    <WidgetState query={query}>
      {(d) => (
        <ul className="quality">
          <li>
            <CompletenessRing score={d.completeness?.average ?? null} size={40} />
            <div>
              <div className="quality-label">{t('dashboard.quality.average')}</div>
              <div className="muted">
                {d.completeness ? `${d.completeness.channel} · ${locale.toUpperCase()}` : t('dashboard.quality.noRules')}
              </div>
            </div>
          </li>
          {d.completeness && (
            <li>
              <span className="quality-value">{number(d.completeness.below)}</span>
              <div className="quality-label">{t('dashboard.quality.below', { threshold: d.completeness.threshold })}</div>
            </li>
          )}
          {d.missingImage && (
            <li>
              <span className="quality-value">{number(d.missingImage.count)}</span>
              <div className="quality-label">{t('dashboard.quality.missing', { field: d.missingImage.fieldTitle })}</div>
            </li>
          )}
          {d.awaitingReview && (
            <li>
              <span className="quality-value">{number(d.awaitingReview.count)}</span>
              <div className="quality-label">
                {t('dashboard.quality.review', { places: d.awaitingReview.places.map((p) => p.label).join(', ') })}
              </div>
            </li>
          )}
          <li className="quality-foot muted">{t('dashboard.quality.scope', { count: number(d.total) })}</li>
        </ul>
      )}
    </WidgetState>
  );
}
