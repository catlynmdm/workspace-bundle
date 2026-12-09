import { Link, useSearchParams } from 'react-router';
import { useClasses } from '../api/hooks';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { Tabs } from '../access/ui';
import { ChannelsCard } from './ChannelsCard';
import { ConfigTransfer } from './ConfigTransfer';
import { WorkspaceSettingsForm, type SettingsTab } from './WorkspaceSettingsForm';
import './settings.css';

type Tab = 'classes' | SettingsTab | 'transfer';

const may = (permission: string) => bootstrap.user.admin || !!bootstrap.user.permissions[permission];

/** Class layouts and channels for configurers; runtime settings for settings managers. */
export function SettingsPage() {
  const { t } = useI18n();
  const [params, setParams] = useSearchParams();
  const configure = may('catlyn_workspace_configure_classes');
  const manage = may('catlyn_workspace_manage_settings');
  const tabs: { id: Tab; label: string }[] = [
    ...(configure ? [{ id: 'classes' as const, label: t('settings.ws.tab.classes') }] : []),
    ...(manage
      ? (['general', 'appearance', 'security', 'assets', 'search', 'transfer'] as const).map((id) => ({ id, label: t(`settings.ws.tab.${id}`) }))
      : []),
  ];
  const asked = params.get('tab') as Tab | null;
  const tab = tabs.find((x) => x.id === asked)?.id ?? tabs[0]?.id;

  return (
    <div className="page">
      <div className="page-head">
        <div>
          <h1>{t('settings.title')}</h1>
          <p className="muted">{t('settings.subtitle')}</p>
        </div>
      </div>
      {tabs.length > 1 && <Tabs label={t('settings.title')} tabs={tabs} value={tab} onChange={(id) => setParams({ tab: id }, { replace: true })} />}
      {tab === 'classes' && <ClassCards />}
      {(tab === 'general' || tab === 'appearance' || tab === 'security' || tab === 'assets' || tab === 'search') && <WorkspaceSettingsForm key={tab} tab={tab} />}
      {tab === 'transfer' && <ConfigTransfer />}
    </div>
  );
}

function ClassCards() {
  const { t, number } = useI18n();
  const classes = useClasses();
  return (
    <>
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
    </>
  );
}
