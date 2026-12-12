import type { SVGProps } from 'react';

// Line icons on a 24px grid, drawn for the workspace. Menu items name them by key.
const paths: Record<string, string> = {
  dashboard: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
  class: 'M3.5 12.5 12 4h8v8l-8.5 8.5a1.4 1.4 0 0 1-2 0l-6-6a1.4 1.4 0 0 1 0-2zM16 8.01V8',
  assets: 'M4 5h16v14H4zM4 15l4.5-4.5L13 15M12 13l2.5-2.5L20 16M15.5 8.5h.01',
  integrations: 'M7 7h11l-3-3M17 17H6l3 3',
  users: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2.5 20a6.5 6.5 0 0 1 13 0M16 4.3a3.5 3.5 0 0 1 0 6.4M18.5 14a6.5 6.5 0 0 1 3 6',
  roles: 'M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6zM9 12l2 2 4-4',
  settings:
    'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
  search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
  bell: 'M6 9a6 6 0 1 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9zM10 20a2 2 0 0 0 4 0',
  language: 'M4 5h9M8.5 3v2M6 5c.5 3.5 3 6.5 6 8M11 5c-.8 4.2-3.5 7.6-7 9.5M13 21l4-9 4 9M14.5 18h5',
  chevronDown: 'M6 9l6 6 6-6',
  chevronRight: 'M9 6l6 6-6 6',
  folder: 'M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2.5h8.5A1.5 1.5 0 0 1 21 9v9.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z',
  collapse: 'M11 17l-5-5 5-5M18 17l-5-5 5-5',
  expand: 'M13 17l5-5-5-5M6 17l5-5-5-5',
  menu: 'M4 6h16M4 12h16M4 18h16',
  close: 'M6 6l12 12M18 6 6 18',
  user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.5 21a7.5 7.5 0 0 1 15 0',
  lock: 'M6 11h12v10H6zM8.5 11V7.5a3.5 3.5 0 0 1 7 0V11',
  key: 'M14.5 13.5a5 5 0 1 0-4-4L3 17v4h4v-2h2v-2h2l1.5-1.5M16.5 7.5h.01',
  logout: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
  external: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
  eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
  eyeOff: 'M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-2.6 3.4M6.6 6.6C3.8 8.3 2 12 2 12s3.5 7 10 7a9.6 9.6 0 0 0 4.4-1M9.9 9.9a3 3 0 0 0 4.2 4.2',
  calendar: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
  info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5M12 8h.01',
  edit: 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
  more: 'M5 12h.01M12 12h.01M19 12h.01',
  download: 'M12 4v11M7 10l5 5 5-5M4 20h16',
  upload: 'M12 20V8M6 14l6-6 6 6M4 4h16',
  plus: 'M12 5v14M5 12h14',
  columns: 'M4 5h16v14H4zM9.5 5v14M14.5 5v14',
  filterOff: 'M4 5h16l-6 7.5V19l-4-2v-4.5zM3 3l18 18',
  views: 'M4 6h16M4 12h10M4 18h7',
  tag: 'M3.5 12.5 12 4h8v8l-8.5 8.5a1.4 1.4 0 0 1-2 0l-6-6a1.4 1.4 0 0 1 0-2zM16 8.01V8',
  trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
  arrowLeft: 'M19 12H5M11 6l-6 6 6 6',
  workflow: 'M6 3v12M6 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM18 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM18 9a9 9 0 0 1-9 9',
  history: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2',
  link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
  filter: 'M4 5h16l-6 7.5V19l-4-2v-4.5z',
  publish: 'M12 16V4M7 9l5-5 5 5M4 20h16',
  unpublish: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM5.6 5.6l12.8 12.8',
  compare: 'M8 3v18M16 3v18M3 8h5M16 16h5',
  layers: 'M12 3l9 5-9 5-9-5zM3 13l9 5 9-5',
  gauge: 'M3.5 16a9 9 0 1 1 17 0M12 13l4-5M12 13h.01',
  text: 'M4 6h16M4 10h16M4 14h10M4 18h7',
  copy: 'M9 9h10v10H9zM5 15V5h10',
  arrowRight: 'M5 12h14M13 6l6 6-6 6',
  alert: 'M12 3l10 18H2zM12 10v4M12 17h.01',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  shield: 'M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6z',
  report: 'M4 4h16v16H4zM8 16v-3M12 16V8M16 16v-6',
  marketplace: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM17 14v6M14 17h6',
};


// Solid versions, drawn for Catlyn on the same grid; used where they exist. Holes use even-odd.
const solid: Record<string, string> = {
  dashboard: 'M5 3h4a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM15 3h4a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM5 13h4a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2zM15 13h4a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2z',
  class: 'M3 11.2V5a2 2 0 0 1 2-2h6.2a2 2 0 0 1 1.4.6l8 8a2 2 0 0 1 0 2.8l-6.2 6.2a2 2 0 0 1-2.8 0l-8-8A2 2 0 0 1 3 11.2zM7.5 9.2a1.7 1.7 0 1 0 0-3.4 1.7 1.7 0 0 0 0 3.4z',
  tag: 'M3 11.2V5a2 2 0 0 1 2-2h6.2a2 2 0 0 1 1.4.6l8 8a2 2 0 0 1 0 2.8l-6.2 6.2a2 2 0 0 1-2.8 0l-8-8A2 2 0 0 1 3 11.2zM7.5 9.2a1.7 1.7 0 1 0 0-3.4 1.7 1.7 0 0 0 0 3.4z',
  assets: 'M5 3.5h14A2.5 2.5 0 0 1 21.5 6v12a2.5 2.5 0 0 1-2.5 2.5H5A2.5 2.5 0 0 1 2.5 18V6A2.5 2.5 0 0 1 5 3.5zM5 17.5h14v-1.8l-4.2-4.2-3.3 3.3-2.2-2.2L5 16.9zM15.8 9.8a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z',
  users: 'M9 11.5a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM1.5 20.5a7.5 7.5 0 0 1 15 0zM17 10.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM17 12.5a5.5 5.5 0 0 1 5.5 5.5v2.5h-4.6a9 9 0 0 0-3-7.6 5.6 5.6 0 0 1 2.1-.4z',
  user: 'M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9zM3.5 21a8.5 8.5 0 0 1 17 0z',
  roles: 'M12 2.3l8.2 3.3v5.8c0 5-3.5 9.3-8.2 10.9-4.7-1.6-8.2-5.9-8.2-10.9V5.6zM10.8 15.8l6-6-1.5-1.5-4.5 4.5-2.2-2.2-1.5 1.5z',
  shield: 'M12 2.3l8.2 3.3v5.8c0 5-3.5 9.3-8.2 10.9-4.7-1.6-8.2-5.9-8.2-10.9V5.6z',
  settings: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
  report: 'M3.5 19h17v2.5h-17zM4.5 12h3.6v5.5H4.5zM10.2 5h3.6v12.5h-3.6zM15.9 8.5h3.6v9h-3.6z',
  edit: 'M14.1 5.1l4.8 4.8L8.6 20.2 3 21l.8-5.6zM15.5 3.7l1.2-1.2a1.8 1.8 0 0 1 2.5 0l2.3 2.3a1.8 1.8 0 0 1 0 2.5l-1.2 1.2z',
  download: 'M10.75 3h2.5v8.6l3.1-3.1 1.8 1.8L12 16.4l-6.15-6.1 1.8-1.8 3.1 3.1zM4 18.5h16v2.5H4z',
  upload: 'M12 3l6.15 6.1-1.8 1.8-3.1-3.1V16h-2.5V7.8l-3.1 3.1-1.8-1.8zM4 18.5h16v2.5H4z',
  publish: 'M12 3l6.15 6.1-1.8 1.8-3.1-3.1V16h-2.5V7.8l-3.1 3.1-1.8-1.8zM4 18.5h16v2.5H4z',
  plus: 'M10.75 4h2.5v6.75H20v2.5h-6.75V20h-2.5v-6.75H4v-2.5h6.75z',
  more: 'M5.5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zM12 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4zM18.5 10a2 2 0 1 1 0 4 2 2 0 0 1 0-4z',
  filter: 'M3 4h18l-7 8.5V20l-4-2v-5.5z',
  bell: 'M12 2.5A6.5 6.5 0 0 1 18.5 9c0 5 2.5 7 2.5 7v1.5H3V16s2.5-2 2.5-7A6.5 6.5 0 0 1 12 2.5zM9.5 19.3h5a2.5 2.5 0 0 1-5 0z',
  trash: 'M9 2.5h6l.8 1.5H20v2.5H4V4h4.2zM5.5 8h13l-1 12.2a2 2 0 0 1-2 1.8h-7a2 2 0 0 1-2-1.8z',
  columns: 'M4 4h4.5v16H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zM10 4h4v16h-4zM15.5 4H20a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4.5z',
  lock: 'M7.5 10V7.5a4.5 4.5 0 0 1 9 0V10h-2.4V7.5a2.1 2.1 0 0 0-4.2 0V10zM5 10h14a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1z',
  info: 'M12 2.5a9.5 9.5 0 1 1 0 19 9.5 9.5 0 0 1 0-19zM10.75 10.5v6.5h2.5v-6.5zM12 6.2a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z',
  integrations: 'M9 2.5h2.5v4h1V2.5H15v4h1.5a1 1 0 0 1 1 1V11a5.5 5.5 0 0 1-4.25 5.35V21.5h-2.5v-5.15A5.5 5.5 0 0 1 6.5 11V7.5a1 1 0 0 1 1-1H9z',
};


export const hasIcon = (name: string | undefined): boolean => !!name && name in paths;

/** One of our icons; solid where a solid version exists, unless `line` asks for the outline. */
export function Icon({ name, size = 18, line, ...rest }: { name: string; size?: number; line?: boolean } & SVGProps<SVGSVGElement>) {
  const filled = !line ? solid[name] : undefined;
  if (filled) {
    return (
      <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" fillRule="evenodd" clipRule="evenodd" aria-hidden focusable="false" {...rest}>
        <path d={filled} />
      </svg>
    );
  }
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={1.8}
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden
      focusable="false"
      {...rest}
    >
      <path d={paths[name] ?? paths.class} />
    </svg>
  );
}

/** For the icon sheet in tests and docs. */
export const iconNames = { line: Object.keys(paths), solid: Object.keys(solid) };

/** A menu icon: one of ours by name, an Iconoir icon (apps), or an image URL (class icons). */
export function MenuIcon({ icon }: { icon?: string }) {
  if (icon?.includes('/iconoir/')) {
    // an Iconoir outline takes the colour of the menu text
    const mask = `url("${icon}")`;
    return <span className="nav-mask" style={{ maskImage: mask, WebkitMaskImage: mask }} />;
  }
  if (icon && !hasIcon(icon) && (icon.startsWith('/') || icon.startsWith('http'))) {
    return <img className="nav-img" src={icon} alt="" />;
  }
  return <Icon name={icon ?? 'class'} />;
}
