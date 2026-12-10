import { NavLink } from 'react-router';
import * as Tooltip from '@radix-ui/react-tooltip';
import { bootstrap } from '../bootstrap';
import { useMenu, type MenuItemData } from '../api/hooks';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { Icon, MenuIcon } from './icons';
import logo from '../design/logo-light.svg';
import mark from '../design/mark.svg';

/** Menu labels are message keys or plain text from a bundle. */
export function useLabel() {
  const { t } = useI18n();
  return (label: string) => {
    const text = t(label as MessageKey);
    if (text !== label) return text;
    // a section a bundle made up and didn't translate: show its id
    return label.startsWith('nav.section.') ? label.slice('nav.section.'.length) : label;
  };
}

interface Props {
  collapsed: boolean;
  mobile: boolean;
  open: boolean;
  suffix: string;
  onToggle: () => void;
  onNavigate: () => void;
}

export function Sidebar({ collapsed, mobile, open, suffix, onToggle, onNavigate }: Props) {
  const { t, number } = useI18n();
  const label = useLabel();
  const menu = useMenu();

  const link = (item: MenuItemData) => {
    const text = label(item.label);
    const body = (
      <>
        <span className="nav-icon">
          <MenuIcon icon={item.icon} />
        </span>
        <span className="nav-label">{text}</span>
        {!collapsed && item.count !== undefined && <span className="nav-count">{number(item.count)}</span>}
      </>
    );
    const el = item.path ? (
      <NavLink
        to={`${item.path}${suffix}`}
        end={item.path === '/'}
        className="nav-item"
        onClick={onNavigate}
      >
        {body}
      </NavLink>
    ) : (
      <a href={item.href} className="nav-item">
        {body}
      </a>
    );
    if (!collapsed) return el;
    return (
      <Tooltip.Root>
        <Tooltip.Trigger asChild>{el}</Tooltip.Trigger>
        <Tooltip.Portal>
          <Tooltip.Content className="tooltip" side="right" sideOffset={8}>
            {text}
            {item.count !== undefined && <span className="tooltip-count"> · {number(item.count)}</span>}
          </Tooltip.Content>
        </Tooltip.Portal>
      </Tooltip.Root>
    );
  };

  const toggleLabel = mobile ? t('nav.close') : t(collapsed ? 'nav.expand' : 'nav.collapse');

  return (
    <Tooltip.Provider delayDuration={200}>
      <aside
        id="sidebar"
        className={`sidebar${collapsed ? ' is-collapsed' : ''}${mobile ? ' is-drawer' : ''}${open ? ' is-open' : ''}`}
        aria-hidden={mobile && !open ? true : undefined}
      >
        <NavLink to={`/${suffix}`} className="brand" aria-label={bootstrap.title} onClick={onNavigate}>
          <img src={collapsed ? (bootstrap.theme?.logo_mark ?? mark) : (bootstrap.theme?.logo ?? logo)} alt={bootstrap.title} />
        </NavLink>
        <nav className="nav" aria-label={t('nav.main')}>
          {menu.isLoading && <div className="nav-skeleton" />}
          {menu.data?.map((section) => (
            <div key={section.id} className="nav-section">
              {collapsed ? (
                <hr className="nav-rule" />
              ) : (
                <div className="nav-heading">{section.label ?? label(`nav.section.${section.id}`)}</div>
              )}
              <ul>
                {section.items.map((item) => (
                  <li key={item.id}>{link(item)}</li>
                ))}
              </ul>
            </div>
          ))}
        </nav>
        <button
          type="button"
          className="nav-toggle"
          onClick={onToggle}
          aria-controls="sidebar"
          aria-expanded={!collapsed}
          title={`${toggleLabel} (${t('nav.shortcut')})`}
        >
          <Icon name={mobile ? 'close' : collapsed ? 'expand' : 'collapse'} />
          {!collapsed && <span>{toggleLabel}</span>}
        </button>
      </aside>
    </Tooltip.Provider>
  );
}
