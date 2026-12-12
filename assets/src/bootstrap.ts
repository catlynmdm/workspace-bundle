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

// Rendered by the server into the page shell.
export const bootstrap: Bootstrap = JSON.parse(
  document.getElementById('catlyn-workspace-bootstrap')?.textContent ?? '{}',
);

export const isSignedIn = () => bootstrap.user !== null && bootstrap.user !== undefined;

/** Full URL of a workspace path, e.g. '/login' → '/app/login'. */
export const appUrl = (path: string) => `${bootstrap.basePath}${path}`;
