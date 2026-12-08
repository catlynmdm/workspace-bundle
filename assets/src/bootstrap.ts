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
}

export interface Bootstrap {
  title: string;
  basePath: string;
  apiBase: string;
  /** Set only for users who may open the classic admin. */
  adminUrl: string | null;
  csrfToken: string;
  logoutToken?: string;
  language: string;
  locales: string[];
  /** flag image of each language, as the classic admin shows it */
  flags?: Record<string, string>;
  /** where asset files live, for the storage icon */
  assetStorage?: 'local' | 's3' | 'azure' | 'other';
  defaultPageSize?: number;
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
