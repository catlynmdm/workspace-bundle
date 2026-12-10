import { appUrl, bootstrap } from '../bootstrap';

export class ApiError extends Error {
  constructor(public status: number, message: string, public body?: unknown) {
    super(message);
  }
}

type Query = Record<string, string | number | boolean | undefined | null>;

function url(path: string, query?: Query): string {
  const params = new URLSearchParams();
  Object.entries(query ?? {}).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '') params.set(k, String(v));
  });
  const qs = params.toString();
  return `${bootstrap.apiBase}${path}${qs ? `?${qs}` : ''}`;
}

/**
 * Asks the server for the session's current tokens. Signing in to the classic admin in the
 * same browser renews them, so a page loaded before that would otherwise fail every write.
 */
export async function refreshTokens(): Promise<void> {
  const tokens = await api<{ csrfToken: string; logoutToken: string }>('/account/tokens');
  bootstrap.csrfToken = tokens.csrfToken;
  bootstrap.logoutToken = tokens.logoutToken;
}

const isCsrfFailure = (status: number, body: unknown) =>
  status === 403 && /csrf/i.test(String((body as { message?: string } | null)?.message ?? ''));

export async function api<T>(path: string, init: RequestInit & { query?: Query } = {}, retried = false): Promise<T> {
  const { query, ...rest } = init;
  const response = await fetch(url(path, query), {
    credentials: 'same-origin',
    ...rest,
    headers: {
      ...(rest.headers as Record<string, string> | undefined),
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'x-catlyn-csrf-token': bootstrap.csrfToken,
      ...(rest.body && !(rest.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
    },
  });

  if (response.status === 401) {
    // signed out or timed out: back to the login, then to this page
    const here = window.location.pathname + window.location.search;
    window.location.href = `${appUrl('/login')}?redirect=${encodeURIComponent(here)}`;
    throw new ApiError(401, 'Session expired');
  }

  const body = response.headers.get('content-type')?.includes('json') ? await response.json() : null;
  if (!retried && isCsrfFailure(response.status, body)) {
    await refreshTokens();
    return api<T>(path, init, true);
  }
  if (!response.ok) {
    const message = (body && (body.message || body.error)) || response.statusText;
    throw new ApiError(response.status, String(message), body);
  }
  return body as T;
}
