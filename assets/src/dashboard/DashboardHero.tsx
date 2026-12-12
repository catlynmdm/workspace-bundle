import { Link } from 'react-router';
import { bootstrap } from '../bootstrap';
import { useMenu, useWidgetData } from '../api/hooks';
import { band, useReadiness } from './readiness';
import type { ClassSummary, DashboardWidget } from '../api/types';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { CompletenessRing } from '../components/CompletenessRing';
import { Icon, MenuIcon } from '../layout/icons';
import { useLabel } from '../layout/Sidebar';

interface Quality {
  missingImage: { count: number; fieldTitle: string } | null;
  awaitingReview: { count: number; places: { label: string }[] } | null;
}

function greeting(): MessageKey {
  const hour = new Date().getHours();
  return hour < 12 ? 'dashboard.hero.morning' : hour < 18 ? 'dashboard.hero.afternoon' : 'dashboard.hero.evening';
}

/** Greeting, the state of the main class and shortcuts to the pages this user has. */
export function DashboardHero({ cls, locale, channel }: { cls: ClassSummary; locale: string; channel: string | null }) {
  const { t, number, uiLocale } = useI18n();
  const label = useLabel();
  const menu = useMenu();
  const scope: DashboardWidget = { id: 'hero', type: 'quality', title: null, class: cls.name, range: 'all', from: null, to: null, size: 1, options: {} };
  const quality = useWidgetData<Quality>(scope, locale, channel).data;
  const readiness = useReadiness(cls.name).data;
  const languages = new Intl.DisplayNames([uiLocale], { type: 'language' });

  const percent = readiness?.percent ?? null;
  // the weakest channel language is the first thing to work on
  const weakest = (readiness?.channels ?? [])
    .flatMap((c) => c.locales.filter((l) => l.percent !== null && l.percent < 100).map((l) => ({ channel: c.name, ...l })))
    .sort((x, y) => x.percent! - y.percent!)[0];
  const facts = [
    readiness && readiness.ready !== null && { key: 'ready', count: readiness.ready, of: readiness.total, text: t('dashboard.hero.ready', { total: number(readiness.total) }) },
    quality?.awaitingReview && { key: 'review', count: quality.awaitingReview.count, text: t('dashboard.hero.review') },
    quality?.missingImage && { key: 'image', count: quality.missingImage.count, text: t('dashboard.hero.missing', { field: quality.missingImage.fieldTitle }) },
  ].filter((f): f is { key: string; count: number; of?: number; text: string } => !!f);

  const items = (menu.data ?? []).flatMap((section) => section.items.map((item) => ({ ...item, section: section.id })));
  const has = (path: string) => items.some((item) => item.path === path);
  const actions = [
    { key: 'create', to: `/classes/${cls.name}/new?locale=${locale}`, icon: <Icon name="plus" />, title: t('list.create', { name: cls.title }), text: t('dashboard.action.create') },
    has('/assets') && { key: 'assets', to: '/assets', icon: <Icon name="upload" />, title: t('dashboard.action.assets'), text: t('dashboard.action.assetsText') },
    has('/reports') && { key: 'reports', to: '/reports', icon: <Icon name="report" />, title: t('dashboard.action.reports'), text: t('dashboard.action.reportsText') },
    // apps that are switched on; one that is only shown in a demo is not a shortcut
    ...items
      .filter((item) => item.section === 'apps' && item.path?.startsWith('/apps/open/') && item.tag !== 'demo')
      .map((item) => ({ key: item.id, to: item.path!, icon: <MenuIcon icon={item.icon} />, title: label(item.label), text: t('dashboard.action.app') })),
  ]
    .filter((a): a is { key: string; to: string; icon: React.ReactElement; title: string; text: string } => !!a)
    .slice(0, 4);

  return (
    <>
      <section className="hero">
        <div className="hero-text">
          <p className="hero-eyebrow">{t(greeting(), { name: bootstrap.user.displayName || bootstrap.user.name })}</p>
          <h1>
            {percent !== null
              ? t('dashboard.hero.headline', { name: cls.title, percent: number(percent / 100, { style: 'percent' }) })
              : t('dashboard.hero.plain', { count: number(cls.count), name: cls.title })}
          </h1>
          {weakest && (
            <p className="hero-hint">
              {t('dashboard.hero.weakest', {
                channel: weakest.channel,
                language: languages.of(weakest.locale) ?? weakest.locale,
                percent: number(weakest.percent! / 100, { style: 'percent' }),
              })}
            </p>
          )}
          {facts.length > 0 && (
            <ul className="hero-facts">
              {facts.map((f) => (
                <li key={f.key} className={f.key !== 'ready' && f.count ? 'is-open' : undefined}>
                  <strong>{number(f.count)}</strong> {f.text}
                </li>
              ))}
            </ul>
          )}
        </div>
        {readiness && percent !== null && (
          <div className="hero-score">
            <div className="hero-ring">
              <CompletenessRing score={percent} size={104} label={t('dashboard.hero.score')} />
              <div className="hero-score-label">{t('dashboard.hero.score')}</div>
            </div>
            <ul className="hero-cells" aria-label={t('dashboard.type.channels')}>
              {readiness.channels.flatMap((c) =>
                c.locales
                  .filter((l) => l.percent !== null)
                  .map((l) => (
                    <li key={`${c.code}-${l.locale}`}>
                      <span className="hero-cell-name">
                        {c.name} <span>{l.locale.toUpperCase()}</span>
                      </span>
                      <span className={`hero-cell-bar band-${band(l.percent!)}`}>
                        <span style={{ width: `${l.percent}%` }} />
                      </span>
                      <span className="hero-cell-value">{number(l.percent! / 100, { style: 'percent' })}</span>
                    </li>
                  )),
              )}
            </ul>
          </div>
        )}
      </section>

      <nav className="quick" aria-label={t('dashboard.action.label')}>
        {actions.map((a) => (
          <Link key={a.key} to={a.to} className="quick-item">
            <span className="quick-icon" aria-hidden>
              {a.icon}
            </span>
            <span className="quick-text">
              <strong>{a.title}</strong>
              <span>{a.text}</span>
            </span>
            <Icon name="arrowRight" size={16} />
          </Link>
        ))}
      </nav>
    </>
  );
}
