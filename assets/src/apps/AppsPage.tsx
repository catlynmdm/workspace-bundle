import { useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { Confirm, Switch, Tabs, useToast } from '../access/ui';
import { EmptyState, ErrorState } from '../components/States';
import { Icon } from '../layout/icons';
import { useApps, useInstallApp, useSwitchApp, useUninstallApp, type AppInfo } from './api';
import '../access/access.css';
import './apps.css';

type Tab = 'all' | 'installed' | 'build';

/**
 * A full-colour icon file as it is; an Iconoir outline in white on the app's colour; an app
 * without an icon shows its initials.
 */
export function AppTile({ app, size = 44 }: { app: Pick<AppInfo, 'name' | 'icon' | 'color'>; size?: number }) {
  const style = { width: size, height: size, background: app.color ?? undefined };
  if (app.icon && !app.icon.includes('/iconoir/')) {
    return <img className="app-tile app-tile-img" src={app.icon} alt="" width={size} height={size} />;
  }
  if (!app.icon) {
    const letters = app.name.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase();
    return <span className="app-tile" style={{ ...style, fontSize: size * 0.36 }} aria-hidden>{letters}</span>;
  }
  const mask = `url("${app.icon}")`;
  return (
    <span className="app-tile" style={style} aria-hidden>
      <span className="app-tile-icon" style={{ maskImage: mask, WebkitMaskImage: mask }} />
    </span>
  );
}

/** Logos (or names) of the services an app connects to. */
export function WorksWith({ app }: { app: Pick<AppInfo, 'worksWith'> }) {
  const { t } = useI18n();
  if (!app.worksWith?.length) return null;
  return (
    <div className="app-with">
      <span className="app-with-label">{t('apps.worksWith')}</span>
      <ul>
        {app.worksWith.map((w) => (
          <li key={w.name} title={w.name}>
            {w.logo && <img src={w.logo} alt="" width={16} height={16} />}
            {w.name}
          </li>
        ))}
      </ul>
    </div>
  );
}

/** A line to paste into a terminal or a file, with a copy button. */
function CopyLine({ text }: { text: string }) {
  const { t } = useI18n();
  const [copied, setCopied] = useState(false);
  const copy = () => {
    void navigator.clipboard?.writeText(text).then(() => {
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1500);
    });
  };
  return (
    <div className="app-copy">
      <code>{text}</code>
      <button type="button" className="btn btn-sm" onClick={copy} aria-label={t('apps.copy')}>
        <Icon name={copied ? 'check' : 'copy'} size={14} line />
        {copied ? t('apps.copied') : t('apps.copy')}
      </button>
    </div>
  );
}

/** Marks an app that a public demo shows without switching it on. */
export function DemoBadge() {
  const { t } = useI18n();
  return <span className="app-status is-demo">{t('demo.badge')}</span>;
}

/** The way to ask for a demo; without an address in the configuration there is nothing to link to. */
export function RequestDemo({ url, small }: { url: string | null; small?: boolean }) {
  const { t } = useI18n();
  if (!url) return null;
  return <a className={`btn btn-primary${small ? ' btn-sm' : ''}`} href={url} target="_blank" rel="noreferrer">{t('demo.request')}</a>;
}

function Status({ app }: { app: AppInfo }) {
  const { t } = useI18n();
  if (app.restricted) return <DemoBadge />;
  if (app.status === 'installed') {
    return <span className={`app-status ${app.enabled ? 'is-on' : 'is-off'}`}>{t(app.enabled ? 'apps.status.on' : 'apps.status.off')}</span>;
  }
  return <span className="app-status">{t(app.status === 'available' ? 'apps.status.available' : 'apps.status.setup')}</span>;
}

function AppCard({ app, admin, contactUrl, highlight, onUninstall, notify }: {
  app: AppInfo;
  admin: boolean;
  contactUrl: string | null;
  highlight: boolean;
  onUninstall: (app: AppInfo) => void;
  notify: (text: string, warn?: boolean) => void;
}) {
  const { t } = useI18n();
  const [steps, setSteps] = useState(false);
  const switchApp = useSwitchApp();
  const install = useInstallApp();
  const failed = (e: unknown) => notify(e instanceof Error ? e.message : String(e), true);

  // a page of this site opens inside the workspace; only an address elsewhere leaves it
  const local = !!app.href && app.href.startsWith('/') && !app.href.startsWith('//');
  const open = app.enabled && (app.path || local ? (
    <Link className="btn btn-sm" to={app.path ?? `/apps/open/${app.id}`}>{t('apps.open')}</Link>
  ) : app.href ? (
    <a className="btn btn-sm" href={app.href}>{t('apps.open')}</a>
  ) : null);

  if (app.restricted) {
    return (
      <article className="app-card" id={`app-${app.id}`}>
        <header className="app-head">
          <AppTile app={app} />
          <div className="app-name">
            <h2>{app.name}</h2>
            <div className="muted">{app.vendor}</div>
          </div>
          <Status app={app} />
        </header>
        <p className="app-text">{app.description}</p>
        {app.tags.length > 0 && (
          <ul className="app-tags">
            {app.tags.map((tag) => <li key={tag}>{tag}</li>)}
          </ul>
        )}
        <WorksWith app={app} />
        <footer className="app-foot">
          <span className="muted">{t('demo.card')}</span>
          <span className="app-foot-gap" />
          <RequestDemo url={contactUrl} small />
        </footer>
      </article>
    );
  }

  return (
    <article className={`app-card${highlight ? ' is-highlight' : ''}`} id={`app-${app.id}`}>
      <header className="app-head">
        <AppTile app={app} />
        <div className="app-name">
          <h2>{app.name}</h2>
          <div className="muted">{[app.vendor, app.version].filter(Boolean).join(' · ')}</div>
        </div>
        <Status app={app} />
      </header>
      <p className="app-text">{app.description}</p>
      {app.tags.length > 0 && (
        <ul className="app-tags">
          {app.tags.map((tag) => <li key={tag}>{tag}</li>)}
        </ul>
      )}
      <WorksWith app={app} />

      {steps && app.status !== 'installed' && (
        <ol className="app-steps">
          {app.status === 'available' && app.package && (
            <li>
              {t('apps.step.require')}
              <CopyLine text={`composer require ${app.package}`} />
            </li>
          )}
          {app.status !== 'registered' && app.bundle && (
            <li>
              {t('apps.step.register')}
              <CopyLine text={`${app.bundle}::class => ['all' => true],`} />
            </li>
          )}
          <li>{t('apps.step.install')}</li>
        </ol>
      )}

      <footer className="app-foot">
        {app.status === 'installed' && (
          <label className="app-switch">
            <Switch
              on={app.enabled}
              label={t(app.enabled ? 'apps.disable' : 'apps.enable', { name: app.name })}
              disabled={switchApp.isPending}
              onChange={(enabled) => switchApp.mutate({ id: app.id, enabled }, {
                onSuccess: () => notify(t(enabled ? 'apps.enabled' : 'apps.disabled', { name: app.name })),
                onError: failed,
              })}
            />
            <span>{t(app.enabled ? 'apps.on' : 'apps.off')}</span>
          </label>
        )}
        <span className="app-foot-gap" />
        {app.docs && <a className="btn-link" href={app.docs} target="_blank" rel="noreferrer">{t('apps.docs')}</a>}
        {open}
        {app.status === 'installed' && admin && app.canUninstall && (
          <button type="button" className="btn btn-sm" onClick={() => onUninstall(app)}>{t('apps.uninstall')}</button>
        )}
        {app.status === 'registered' && (
          <button type="button" className="btn btn-sm btn-primary" disabled={!admin || !app.canInstall || install.isPending}
            title={admin ? undefined : t('apps.adminOnly')}
            onClick={() => install.mutate(app.id, { onSuccess: () => notify(t('apps.installed', { name: app.name })), onError: failed })}>
            {install.isPending ? t('apps.installing') : t('apps.install')}
          </button>
        )}
        {(app.status === 'available' || app.status === 'downloaded') && (
          <button type="button" className="btn btn-sm btn-primary" aria-expanded={steps} onClick={() => setSteps(!steps)}>
            {t(steps ? 'apps.hideSteps' : 'apps.get')}
          </button>
        )}
      </footer>
    </article>
  );
}

/** How a bundle puts itself into the marketplace. */
function BuildAnApp() {
  const { t } = useI18n();
  const extra = `"extra": {
    "catlyn": {
        "bundles": ["Acme\\\\ShopSyncBundle\\\\AcmeShopSyncBundle"],
        "app": {
            "name": "Shop Sync",
            "vendor": "Acme",
            "description": "Sends products to the shop when they are published.",
            "icon": "iconoir:shop",
            "color": "#0E7490",
            "tags": ["Bulk action", "Channel"],
            "href": "/admin/acme/shop-sync",
            "permission": "acme_shop_sync"
        }
    }
}`;
  const config = `catlyn_workspace:
    apps:
        shop-sync:
            name: Shop Sync
            package: acme/shop-sync-bundle
            bundle: Acme\\ShopSyncBundle\\AcmeShopSyncBundle
            icon: iconoir:shop`;
  const check = `public function __construct(private AppManager $apps) {}

if (!$this->apps->isEnabled('shop-sync')) {
    return;
}`;
  return (
    <div className="app-build">
      <section className="card-block">
        <h2>{t('apps.build.describe')}</h2>
        <p>{t('apps.build.describeText')}</p>
        <pre><code>{extra}</code></pre>
      </section>
      <section className="card-block">
        <h2>{t('apps.build.config')}</h2>
        <p>{t('apps.build.configText')}</p>
        <pre><code>{config}</code></pre>
      </section>
      <section className="card-block">
        <h2>{t('apps.build.icon')}</h2>
        <p>
          {t('apps.build.iconText')}{' '}
          <a href="https://iconoir.com/" target="_blank" rel="noreferrer">iconoir.com</a>
        </p>
      </section>
      <section className="card-block">
        <h2>{t('apps.build.off')}</h2>
        <p>{t('apps.build.offText')}</p>
        <pre><code>{check}</code></pre>
      </section>
    </div>
  );
}

export function AppsPage() {
  const { t } = useI18n();
  const [params, setParams] = useSearchParams();
  const [query, setQuery] = useState('');
  const [removing, setRemoving] = useState<AppInfo | null>(null);
  const apps = useApps();
  const uninstall = useUninstallApp();
  const toast = useToast();

  const all = apps.data?.apps ?? [];
  const installed = all.filter((app) => app.status === 'installed' && !app.restricted);
  const asked = params.get('tab');
  const tab: Tab = asked === 'installed' || asked === 'build' ? asked : 'all';
  const off = all.find((app) => app.id === params.get('off') && !app.enabled);

  const shown = useMemo(() => {
    const words = query.trim().toLowerCase();
    return (tab === 'installed' ? installed : all).filter((app) =>
      !words || [app.name, app.vendor, app.description, ...app.tags].join(' ').toLowerCase().includes(words));
  }, [all, installed, tab, query]);

  const tabs = [
    { id: 'all' as const, label: t('apps.tab.all') },
    { id: 'installed' as const, label: t('apps.tab.installed'), count: installed.length },
    { id: 'build' as const, label: t('apps.tab.build') },
  ];

  return (
    <div className="page page-apps">
      <div className="page-head">
        <div>
          <h1>{t('apps.title')}</h1>
          <p className="muted">{t('apps.subtitle', { title: bootstrap.title })}</p>
        </div>
      </div>
      <Tabs label={t('apps.title')} tabs={tabs} value={tab} onChange={(id) => setParams(id === 'all' ? {} : { tab: id }, { replace: true })} />

      {off && <div className="app-note" role="status">{t('apps.offNote', { name: off.name })}</div>}

      {tab === 'build' ? <BuildAnApp /> : (
        <>
          <div className="searchbox app-search">
            <span className="searchbox-icon"><Icon name="search" size={16} /></span>
            <input className="input" type="search" placeholder={t('apps.search')} aria-label={t('apps.search')}
              value={query} onChange={(e) => setQuery(e.target.value)} />
          </div>
          {apps.isError && <ErrorState onRetry={() => void apps.refetch()} />}
          {apps.isLoading && <div className="app-grid"><div className="card-skeleton" /><div className="card-skeleton" /></div>}
          {apps.data && shown.length === 0 && <EmptyState text={t(query ? 'apps.noMatch' : 'apps.none')} />}
          <div className="app-grid">
            {shown.map((app) => (
              <AppCard key={app.id} app={app} admin={!!apps.data?.canInstall} contactUrl={apps.data?.contactUrl ?? null} highlight={app.id === off?.id}
                onUninstall={setRemoving} notify={toast.show} />
            ))}
          </div>
        </>
      )}

      <Confirm
        open={!!removing}
        title={t('apps.uninstallTitle', { name: removing?.name ?? '' })}
        body={t('apps.uninstallText')}
        action={t('apps.uninstall')}
        danger
        busy={uninstall.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={() => removing && uninstall.mutate(removing.id, {
          onSuccess: () => toast.show(t('apps.uninstalled', { name: removing.name })),
          onError: (e) => toast.show(e instanceof Error ? e.message : String(e), true),
          onSettled: () => setRemoving(null),
        })}
      />
      {toast.node}
    </div>
  );
}
