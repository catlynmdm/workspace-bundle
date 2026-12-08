import { Link } from 'react-router';
import { useWidgetData } from '../../api/hooks';
import { useI18n } from '../../i18n';
import type { WidgetProps } from '../registry';
import { WidgetState, iso } from './common';

interface Data {
  items: { id: number; label: string; modified: number; created: boolean; published: boolean; user: string | null }[];
}

export function RecentWidget({ widget, locale, channel }: WidgetProps) {
  const { t, relative, date } = useI18n();
  const query = useWidgetData<Data>(widget, locale, channel);

  return (
    <WidgetState query={query}>
      {(data) =>
        data.items.length ? (
          <ul className="recent">
            {data.items.map((item) => (
              <li key={item.id}>
                <Link to={`/classes/${widget.class}/${item.id}?locale=${locale}`} className="recent-label">
                  {item.label}
                </Link>
                <span className="muted">
                  {t(item.created ? 'dashboard.recent.created' : 'dashboard.recent.updated')}
                  {item.user ? ` · ${item.user}` : ''}
                </span>
                <time dateTime={iso(item.modified)} title={date(iso(item.modified), true)} className="muted">
                  {relative(iso(item.modified))}
                </time>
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
