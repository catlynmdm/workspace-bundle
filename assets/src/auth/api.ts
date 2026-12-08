import { bootstrap } from '../bootstrap';

export interface AuthResult {
  status: number;
  body: { error?: string; redirect?: string; twoFactor?: boolean; ok?: boolean; valid?: boolean; violations?: string[] };
}

/** Calls made before signing in; they carry the login form's CSRF token. */
export async function authCall(path: string, init: { method?: string; body?: unknown } = {}): Promise<AuthResult> {
  try {
    const response = await fetch(`${bootstrap.apiBase}${path}`, {
      method: init.method ?? (init.body === undefined ? 'GET' : 'POST'),
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-Catlyn-Csrf-Token': bootstrap.loginCsrfToken ?? '',
      },
      body: init.body === undefined ? undefined : JSON.stringify(init.body),
    });
    const body = response.headers.get('content-type')?.includes('json') ? await response.json() : {};
    return { status: response.status, body };
  } catch {
    return { status: 0, body: { error: 'generic' } };
  }
}

/** Second sign-in step: scheb reads plain form fields. */
export async function verifyCode(code: string, redirect: string | null): Promise<AuthResult> {
  const form = new URLSearchParams({ _auth_code: code, _csrf_token: bootstrap.twoFactorCsrfToken ?? '' });
  if (redirect) form.set('redirect', redirect);
  try {
    const response = await fetch(`${bootstrap.basePath}/login/2fa-check`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: form,
    });
    const body = response.headers.get('content-type')?.includes('json') ? await response.json() : {};
    return { status: response.status, body };
  } catch {
    return { status: 0, body: { error: 'generic' } };
  }
}

/** The redirect query parameter, if it stays inside the workspace. */
export function requestedPath(): string | null {
  const value = new URLSearchParams(window.location.search).get('redirect');
  return value && value.startsWith('/') && !value.startsWith('//') ? value : null;
}
