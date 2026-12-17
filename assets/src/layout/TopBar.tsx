import { useState } from 'react';
import { Link, useLocation } from 'react-router';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import * as Popover from '@radix-ui/react-popover';
import { appUrl, bootstrap } from '../bootstrap';
import { savePreference, useMenu } from '../api/hooks';
import { ApiError, refreshTokens } from '../api/client';
import { useI18n, LANGUAGE_NAMES } from '../i18n';
import { useDataLocale } from '../useDataLocale';
import { JobsMenu } from '../jobs/JobsMenu';
import { Icon } from './icons';
import { useLabel } from './Sidebar';
import { PasswordDialog } from './AccountDialogs';
import { LocaleSelect } from '../components/Flag';

/** Signs out with a fresh token: one from page load is stale once the classic admin was signed in to. */
async function logout() {
  try {
    await refreshTokens();
  } catch (e) {
    // already signed out: the client is on its way to the login page
    if (e instanceof ApiError && e.status === 401) return;
  }
  const form = document.getElementById('workspace-logout') as HTMLFormElement;
  (form.elements.namedItem('_csrf_token') as HTMLInputElement).value = bootstrap.logoutToken ?? '';
  form.submit();
}

/** Section and page of the menu entry the current path belongs to. */
function useCrumbs(): { section: string; item: string; path: string }[] {
  const { pathname } = useLocation();
  const menu = useMenu();
  const label = useLabel();
  let best: { section: string; item: string; path: string } | null = null;
  for (const section of menu.data ?? []) {
    for (const item of section.items) {
      if (!item.path) continue;
      const hit = item.path === '/' ? pathname === '/' : pathname === item.path || pathname.startsWith(`${item.path}/`);
      if (hit && (!best || item.path.length > best.path.length)) {
        best = { section: section.label ?? label(`nav.section.${section.id}`), item: label(item.label), path: item.path };
      }
    }
  }
  return best ? [best] : [];
}

export function TopBar({ suffix, onMenu, mobile }: { suffix: string; onMenu: () => void; mobile: boolean }) {
  const { t } = useI18n();
  const [locale, setLocale] = useDataLocale();
  const crumbs = useCrumbs();
  const [dialog, setDialog] = useState<'password' | null>(null);
  const user = bootstrap.user;
  const initials = user.displayName
    .split(/\s+/)
    .map((p) => p[0])
    .join('')
    .slice(0, 2)
    .toUpperCase();

  /** One flag picker: the interface language, and the data language too where the data has it. */
  const chooseLanguage = async (language: string) => {
    if (language === user.language) return;
    await savePreference('uiLanguage', language).catch(() => undefined);
    const url = new URL(window.location.href);
    if (bootstrap.locales.includes(language)) url.searchParams.set('locale', language);
    else url.searchParams.delete('locale');
    window.location.replace(url.toString());
  };
  const languageSwitch = !bootstrap.languageLocked && bootstrap.uiLanguages.length > 1;

  return (
    <header className="topbar">
      {mobile && (
        <button type="button" className="icon-btn" aria-label={t('nav.open')} aria-controls="sidebar" onClick={onMenu}>
          <Icon name="menu" />
        </button>
      )}
      <nav className="breadcrumb" aria-label={t('top.breadcrumb')}>
        {crumbs.map((c) => (
          <ol key={c.path}>
            <li>{c.section}</li>
            <li>
              <Link to={`${c.path}${suffix}`} aria-current="page">
                {c.item}
              </Link>
            </li>
          </ol>
        ))}
      </nav>
      <button
        type="button"
        className="quicksearch"
        onClick={() => window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true }))}
      >
        <Icon name="search" size={16} />
        <span className="quicksearch-text">{t('palette.open')}</span>
        <kbd>{navigator.platform.includes('Mac') ? '⌘K' : 'Ctrl K'}</kbd>
      </button>
      <div className="topbar-actions">
        <JobsMenu />
        {bootstrap.demoContactUrl && (
          <a className="btn btn-primary topbar-cta" href={bootstrap.demoContactUrl} target="_blank" rel="noreferrer">
            <Icon name="calendar" size={15} /> {t('top.bookDemo')}
          </a>
        )}
        {languageSwitch ? (
          <div className="locale" title={t('top.uiLanguage')}>
            <LocaleSelect
              label={t('top.uiLanguage')}
              locales={bootstrap.uiLanguages}
              names={LANGUAGE_NAMES}
              value={user.language}
              onChange={(l) => void chooseLanguage(l)}
            />
          </div>
        ) : (
          <div className="locale" title={t('app.dataLocale')}>
            <span className="locale-caption">{t('app.dataLocale')}</span>
            <LocaleSelect label={t('app.dataLocale')} value={locale} onChange={setLocale} />
          </div>
        )}
        <Popover.Root>
          <Popover.Trigger className="icon-btn" aria-label={t('top.notifications')}>
            <Icon name="bell" />
          </Popover.Trigger>
          <Popover.Portal>
            <Popover.Content className="menu notifications" align="end" sideOffset={6}>
              <div className="menu-head">
                <strong>{t('top.notifications')}</strong>
              </div>
              <p className="muted notifications-empty">{t('top.noNotifications')}</p>
            </Popover.Content>
          </Popover.Portal>
        </Popover.Root>
        <Dropdown.Root>
          <Dropdown.Trigger className="user-btn">
            <span className="avatar" aria-hidden>
              {initials}
            </span>
            <span className="user-btn-text">
              <strong title={user.displayName}>{user.displayName.split(/\s+/)[0]}</strong>
              <span>{t(user.admin ? 'user.admin' : 'user.editor')}</span>
            </span>
            <Icon name="chevronDown" size={14} />
          </Dropdown.Trigger>
          <Dropdown.Portal>
            <Dropdown.Content className="menu" align="end" sideOffset={6}>
              <div className="menu-head">
                <strong>{user.displayName}</strong>
                {user.email && <span>{user.email}</span>}
              </div>
              <Dropdown.Item className="menu-item menu-icon-item" asChild>
                <Link to="/account">
                  <Icon name="user" size={16} />
                  {t('user.account')}
                </Link>
              </Dropdown.Item>
              <Dropdown.Item className="menu-item menu-icon-item" onSelect={() => setDialog('password')}>
                <Icon name="key" size={16} />
                {t('user.password')}
              </Dropdown.Item>
              <Dropdown.Separator className="menu-sep" />
              <Dropdown.Item
                className="menu-item menu-icon-item"
                onSelect={logout}
              >
                <Icon name="logout" size={16} />
                {t('app.logout')}
              </Dropdown.Item>
            </Dropdown.Content>
          </Dropdown.Portal>
        </Dropdown.Root>
      </div>
      <form id="workspace-logout" method="post" action={appUrl('/logout')} hidden>
        <input type="hidden" name="_csrf_token" defaultValue={bootstrap.logoutToken ?? ''} />
      </form>
      <PasswordDialog open={dialog === 'password'} onClose={() => setDialog(null)} />
    </header>
  );
}
