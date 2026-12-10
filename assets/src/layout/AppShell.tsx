import { Suspense, useEffect } from 'react';
import { Outlet, useLocation } from 'react-router';
import { appUrl } from '../bootstrap';
import { savePreference } from '../api/hooks';
import { useDataLocale } from '../useDataLocale';
import { CommandPalette } from '../components/CommandPalette';
import { Sidebar } from './Sidebar';
import { TopBar } from './TopBar';
import { useSidebar } from './useSidebar';

export function AppShell() {
  const [locale] = useDataLocale();
  const { pathname, search } = useLocation();
  const sidebar = useSidebar();
  // links keep the data language and channel the user picked
  const keepParams = new URLSearchParams(search);
  const kept = new URLSearchParams(['locale', 'channel'].flatMap((k) => (keepParams.get(k) ? [[k, keepParams.get(k)!]] : [])));
  const suffix = kept.toString() ? `?${kept}` : '';

  // remembered so the next sign-in lands here
  useEffect(() => {
    const timer = window.setTimeout(() => savePreference('lastPath', appUrl(pathname) + search).catch(() => undefined), 1500);
    return () => window.clearTimeout(timer);
  }, [pathname, search]);

  return (
    <div className={`shell${sidebar.collapsed ? ' is-collapsed' : ''}`}>
      <Sidebar
        collapsed={sidebar.collapsed}
        mobile={sidebar.mobile}
        open={sidebar.drawerOpen}
        suffix={suffix}
        onToggle={sidebar.toggle}
        onNavigate={() => sidebar.setDrawerOpen(false)}
      />
      {sidebar.mobile && sidebar.drawerOpen && <div className="drawer-scrim" onClick={() => sidebar.setDrawerOpen(false)} />}
      <div className="main">
        <TopBar suffix={suffix} mobile={sidebar.mobile} onMenu={() => sidebar.setDrawerOpen(true)} />
        <main className="content">
          {/* pages in chunks of their own show an empty content area while they load */}
          <Suspense fallback={<div aria-busy="true" />}>
            <Outlet />
          </Suspense>
        </main>
        <CommandPalette locale={locale} />
      </div>
    </div>
  );
}
