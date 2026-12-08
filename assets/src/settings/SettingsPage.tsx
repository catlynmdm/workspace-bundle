import { Link } from 'react-router';
import { useClasses } from '../api/hooks';
import { useI18n } from '../i18n';
import { ChannelsCard } from './ChannelsCard';

export function SettingsPage() {
  const { t, number } = useI18n();
  const classes = useClasses();
  return (
    <div className="page">
      <div className="page-head">
        <div>
          <h1>{t('settings.title')}</h1>
          <p className="muted">{t('settings.subtitle')}</p>
        </div>
      </div>
      <div className="cards">
        {classes.data?.map((c) => (
          <Link key={c.id} to={`/settings/classes/${c.name}`} className="card">
            {c.icon && <img src={c.icon} alt="" className="card-icon" />}
            <div>
              <div className="card-title">{c.title}</div>
              <div className="muted">{t('home.records', { count: number(c.count) })}</div>
            </div>
          </Link>
        ))}
      </div>
      <ChannelsCard />
    </div>
  );
}
