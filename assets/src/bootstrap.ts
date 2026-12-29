export interface BootstrapUser {
  id: number;
  name: string;
  displayName: string;
  email: string | null;
  language: string;
  admin: boolean;
  permissions: Record<string, boolean>;
  twoFactor?: boolean;
}

export interface PasswordPolicy {
  min_length: number;
  uppercase: boolean;
  lowercase: boolean;
  digit: boolean;
  symbol: boolean;
}

export interface SsoButton {
  label: string;
  url: string;
  icon: string | null;
  /** The label per interface language, when the server has translations for it. */
  labels?: Record<string, string>;
  /** an example in a public demo: selecting it explains how to get single sign-on */
  demo?: boolean;
}

/** The look from the bundle config or Settings; null logos mean the built-in ones. */
export interface Theme {
  action: string;
  accent: string;
  logo: string | null;
  logo_inverse: string | null;
  logo_mark: string | null;
  favicon: string | null;
}

/** A configured button on the object page that sends the object to another system. */
export interface ObjectAction {
  id: string;
  /** name of the system, shown as "Send to …" */
  target: string;
  label: string | null;
  icon: string | null;
  /** class names that get the button; empty means all */
  classes: string[];
  url: string | null;
  /** in a public demo the button only says it is not available */
  demo: boolean;
}

export interface Bootstrap {
  /** flag image of each language, as the classic admin shows it */
  flags?: Record<string, string>;
  title: string;
  theme?: Theme;
  basePath: string;
  apiBase: string;
  /** Set only for users who may open the classic admin. */
  adminUrl: string | null;
  csrfToken: string;
  logoutToken?: string;
  language: string;
  uiLanguages: string[];
  /** a public demo follows the browser language and shows no switcher */
  languageLocked?: boolean;
  objectActions?: ObjectAction[];
  locales: string[];
  /** where asset files live, for the storage icon */
  assetStorage?: 'local' | 's3' | 'azure' | 'other';
  defaultPageSize?: number;
  /** Set in a public demo: where "Book a demo" in the top bar leads. */
  demoContactUrl?: string | null;
  /** ES module URLs loaded before the app starts. */
  extensions?: string[];
  passwordPolicy: PasswordPolicy;
  preferences?: Record<string, unknown>;
  /** The signed-in user. The login pages get null and only run code under auth/. */
  user: BootstrapUser;
  loginCsrfToken?: string;
  twoFactorCsrfToken?: string | null;
  ssoButtons?: SsoButton[];
  /** A public demo account, shown on the login page. */
  demoLogin?: { username: string; password: string } | null;
}

/** A path on this site, such as '/app': no scheme and no '//host'. */
export const safePath = (value: unknown): string =>
  typeof value === 'string' && /^\/(?![/\\])[^\s"'<>\\]*$/.test(value) ? value : '';

/**
 * A link or image address someone configured: a path on this site or an http(s) URL.
 * Image addresses may also be inline images. Anything else, such as javascript:, gives null.
 */
export const safeUrl = (value: unknown, image = false): string | null => {
  if (typeof value !== 'string' || value === '') return null;
  if (safePath(value)) return value;
  if (image && /^data:image\/(png|gif|jpe?g|webp|svg\+xml)[;,]/i.test(value)) return value;
  try {
    const url = new URL(value);
    return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
  } catch {
    return null;
  }
};

/**
 * A link someone clicks, such as a sign-in button: what safeUrl allows, or a mailto: address.
 * Not for addresses the app loads itself (images, extension modules).
 */
export const safeLink = (value: unknown): string | null => {
  if (typeof value === 'string' && /^mailto:[^\s"'<>\\]+$/i.test(value)) return value;
  return safeUrl(value);
};

/**
 * Rendered by the server into the page shell. The paths and the configurable links and logos
 * are checked here once, so the rest of the app can put them in href and src as they are.
 */
function readBootstrap(): Bootstrap {
  const data: Bootstrap = JSON.parse(document.getElementById('catlyn-workspace-bootstrap')?.textContent ?? '{}');
  data.basePath = safePath(data.basePath);
  data.apiBase = safePath(data.apiBase);
  data.adminUrl = data.adminUrl ? safePath(data.adminUrl) || null : null;
  if (data.theme) {
    for (const key of ['logo', 'logo_inverse', 'logo_mark', 'favicon'] as const) {
      data.theme[key] = safeUrl(data.theme[key], true);
    }
  }
  if (data.demoContactUrl) data.demoContactUrl = safeLink(data.demoContactUrl);
  if (data.ssoButtons) {
    data.ssoButtons = data.ssoButtons
      .map((b) => ({ ...b, url: safeLink(b.url) ?? '', icon: safeUrl(b.icon, true) }))
      .filter((b) => b.url !== '');
  }
  if (data.objectActions) {
    data.objectActions = data.objectActions
      .map((a) => ({ ...a, url: a.url ? safePath(a.url) || null : null, icon: safeUrl(a.icon, true) }))
      .filter((a) => a.demo || a.url !== null);
  }
  if (data.extensions) data.extensions = data.extensions.filter((e) => safeUrl(e) !== null);
  if (data.flags) {
    data.flags = Object.fromEntries(Object.entries(data.flags).filter(([, url]) => safeUrl(url, true) !== null));
  }
  return data;
}

export const bootstrap: Bootstrap = readBootstrap();

export const isSignedIn = () => bootstrap.user !== null && bootstrap.user !== undefined;

/** Full URL of a workspace path, e.g. '/login' → '/app/login'. */
export const appUrl = (path: string) => `${bootstrap.basePath}${path}`;
