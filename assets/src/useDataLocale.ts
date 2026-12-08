import { useSearchParams } from 'react-router';
import { bootstrap } from './bootstrap';

/** Data locale lives in the URL so links keep the language they were shared in. */
export function useDataLocale(): [string, (locale: string) => void] {
  const [params, setParams] = useSearchParams();
  const fallback = bootstrap.locales.includes(bootstrap.user.language) ? bootstrap.user.language : bootstrap.locales[0];
  const locale = params.get('locale') ?? fallback;
  const setLocale = (next: string) =>
    setParams(
      (prev) => {
        const p = new URLSearchParams(prev);
        p.set('locale', next);
        return p;
      },
      { replace: true },
    );
  return [bootstrap.locales.includes(locale) ? locale : fallback, setLocale];
}

/** Selected output channel, also kept in the URL; null means the first channel. */
export function useChannelParam(): [string | null, (code: string) => void] {
  const [params, setParams] = useSearchParams();
  const set = (code: string) =>
    setParams(
      (prev) => {
        const p = new URLSearchParams(prev);
        p.set('channel', code);
        return p;
      },
      { replace: true },
    );
  return [params.get('channel'), set];
}
