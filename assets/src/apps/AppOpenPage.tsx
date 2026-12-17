import { Link, useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { api } from '../api/client';
import { useI18n } from '../i18n';
import { ErrorState } from '../components/States';
import { AppTile, WorksWith, DemoBadge, RequestDemo } from './AppsPage';
import './apps.css';

interface AppAbout {
  worksWith?: { name: string; logo: string | null }[];
  id: string;
  name: string;
  vendor: string | null;
  description: string;
  tags: string[];
  icon: string | null;
  color: string | null;
  restricted: boolean;
  enabled: boolean;
  /** the app's page on this site, shown inside the workspace layout */
  frame: string | null;
  contactUrl: string | null;
  canManage: boolean;
}

/** An app opened from the sidebar: its page inside the workspace, or why it cannot be opened here. */
export function AppOpenPage() {
  const { t, uiLocale } = useI18n();
  const { id = '' } = useParams();
  const about = useQuery({ queryKey: ['apps', 'about', id], queryFn: () => api<AppAbout>(`/apps/${id}/about`) });

  if (about.isLoading) return <div className="page" aria-busy="true" />;
  if (about.isError || !about.data) return <div className="page"><ErrorState onRetry={() => void about.refetch()} /></div>;
  const app = about.data;

  if (app.frame) {
    // the app page shows itself in the workspace's interface language
    const frame = `${app.frame}${app.frame.includes('?') ? '&' : '?'}lang=${encodeURIComponent(uiLocale)}`;
    return <iframe key={app.id} className="app-frame" title={app.name} src={frame} />;
  }

  return (
    <div className="page">
      <section className="app-showcase">
        <AppTile app={app} size={64} />
        <div>
          <div className="app-showcase-head">
            <h1>{app.name}</h1>
            {app.restricted && <DemoBadge />}
          </div>
          <p className="app-text">{app.description}</p>
          {app.tags.length > 0 && (
            <ul className="app-tags">
              {app.tags.map((tag) => <li key={tag}>{tag}</li>)}
            </ul>
          )}
          <WorksWith app={app} />
          {app.restricted ? (
            <>
              <p className="muted">{t('demo.app.text', { name: app.name })}</p>
              <RequestDemo url={app.contactUrl} />
            </>
          ) : (
            <>
              <p className="muted">{t('apps.offNote', { name: app.name })}</p>
              {app.canManage && <Link className="btn btn-primary" to={`/apps?off=${app.id}`}>{t('nav.marketplace')}</Link>}
            </>
          )}
        </div>
      </section>
    </div>
  );
}
