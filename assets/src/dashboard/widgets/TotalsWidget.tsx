import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import type { WidgetProps } from '../registry';
import { WidgetState } from './common';
import { Icon } from '../../layout/icons';
import { Sparkline } from '../Sparkline';

const ICONS: Record<Tile['key'], string> = { objects: 'class', published: 'check', categories: 'dashboard', users: 'users' };

interface Tile {
  key: 'objects' | 'published' | 'categories' | 'users';
  value: number;
  new?: number;
  of?: number;
  field?: string;
  /** objects at the end of each day of the range */
  series?: number[];
}

export function TotalsWidget({ widget, locale, channel }: WidgetProps) {
  const { t, number } = useI18n();
  const query = useWidgetData<{ tiles: Tile[] }>(widget, locale, channel);

  return (
    <WidgetState query={query}>
      {(data) => (
        <div className="stat-row">
          {data.tiles.map((tile) => (
            <div key={tile.key} className={`stat stat-tile stat-${tile.key}`}>
              <div className="stat-top">
                <div className="stat-label">{t(`dashboard.totals.${tile.key}`)}</div>
                <span className="stat-icon" aria-hidden>
                  <Icon name={ICONS[tile.key]} size={16} />
                </span>
              </div>
              <div className="stat-figure">
                <div className="stat-value">{number(tile.value)}</div>
                {tile.series && <Sparkline values={tile.series} label={t('dashboard.totals.trend')} />}
              </div>
              {tile.key === 'published' && (
                <div className="stat-bar" aria-hidden>
                  <span style={{ width: `${tile.of ? Math.min(100, (tile.value / tile.of) * 100) : 0}%` }} />
                </div>
              )}
              <div className="stat-sub muted">
                {tile.key === 'objects' && (
                  <span className={tile.new ? 'stat-up' : undefined}>{t('dashboard.totals.new', { count: number(tile.new ?? 0) })}</span>
                )}
                {tile.key === 'published' &&
                  t('dashboard.totals.share', { percent: number(tile.of ? tile.value / tile.of : 0, { style: 'percent' }) })}
                {tile.key === 'categories' && t('dashboard.totals.via', { field: tile.field ?? '' })}
                {tile.key === 'users' && t('dashboard.totals.active')}
              </div>
            </div>
          ))}
        </div>
      )}
    </WidgetState>
  );
}
