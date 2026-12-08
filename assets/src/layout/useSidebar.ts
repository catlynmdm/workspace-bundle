import { useCallback, useEffect, useState } from 'react';
import { bootstrap } from '../bootstrap';
import { savePreference } from '../api/hooks';

export const NARROW = 1100;
export const MOBILE = 768;

const widthNow = () => (typeof window === 'undefined' ? 1440 : window.innerWidth);

/** Typing in a field shouldn't toggle the sidebar. */
const isTyping = (target: EventTarget | null) =>
  target instanceof HTMLElement && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));

/**
 * Sidebar state. The user's choice is saved on the server; narrow windows collapse it
 * on their own, and on phones it turns into a drawer.
 */
export function useSidebar() {
  const [preferred, setPreferred] = useState<'expanded' | 'collapsed'>(
    bootstrap.preferences?.sidebar === 'collapsed' ? 'collapsed' : 'expanded',
  );
  const [width, setWidth] = useState(widthNow);
  const [drawerOpen, setDrawerOpen] = useState(false);
  // a toggle in a narrow window only lasts until the window is resized
  const [override, setOverride] = useState<boolean | null>(null);

  useEffect(() => {
    const onResize = () => {
      setWidth(widthNow());
      setOverride(null);
    };
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  const mobile = width < MOBILE;
  const collapsed = mobile ? false : override ?? (width < NARROW || preferred === 'collapsed');

  const toggle = useCallback(() => {
    if (mobile) {
      setDrawerOpen((o) => !o);
      return;
    }
    if (width < NARROW) {
      setOverride(!collapsed);
      return;
    }
    const next = collapsed ? 'expanded' : 'collapsed';
    setPreferred(next);
    setOverride(null);
    savePreference('sidebar', next).catch(() => undefined);
  }, [mobile, width, collapsed]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === '[' && !e.ctrlKey && !e.metaKey && !e.altKey && !isTyping(e.target)) {
        e.preventDefault();
        toggle();
      }
      if (e.key === 'Escape') setDrawerOpen(false);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [toggle]);

  return { collapsed, mobile, drawerOpen, setDrawerOpen, toggle };
}
