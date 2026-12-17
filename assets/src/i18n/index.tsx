import { format } from './format';
import { createContext, useContext, useMemo, type ReactNode } from 'react';
import { messages, type MessageKey } from './messages';

/** Each interface language in its own name, for the language pickers. */
export const LANGUAGE_NAMES: Record<string, string> = { en: 'English', de: 'Deutsch', fr: 'Français', it: 'Italiano' };

export interface I18n {
  uiLocale: string;
  t: (key: MessageKey, params?: Record<string, string | number>) => string;
  number: (value: number, options?: Intl.NumberFormatOptions) => string;
  date: (iso: string, withTime?: boolean) => string;
  relative: (iso: string) => string;
}

const Ctx = createContext<I18n | null>(null);

const UNITS: [Intl.RelativeTimeFormatUnit, number][] = [
  ['year', 31536000],
  ['month', 2592000],
  ['week', 604800],
  ['day', 86400],
  ['hour', 3600],
  ['minute', 60],
];

export function createI18n(language: string): I18n {
  const uiLocale = messages[language] ? language : 'en';
  const dict = messages[uiLocale];
  const numberFmt = new Intl.NumberFormat(uiLocale);
  const dateFmt = new Intl.DateTimeFormat(uiLocale, { dateStyle: 'medium' });
  const dateTimeFmt = new Intl.DateTimeFormat(uiLocale, { dateStyle: 'medium', timeStyle: 'short' });
  const relFmt = new Intl.RelativeTimeFormat(uiLocale, { numeric: 'auto' });

  return {
    uiLocale,
    t: (key, params) =>
      format(dict[key] ?? messages.en[key] ?? key, params, uiLocale),
    number: (value, options) => (options ? new Intl.NumberFormat(uiLocale, options).format(value) : numberFmt.format(value)),
    date: (iso, withTime) => (withTime ? dateTimeFmt : dateFmt).format(new Date(iso)),
    relative: (iso) => {
      const seconds = (new Date(iso).getTime() - Date.now()) / 1000;
      for (const [unit, size] of UNITS) {
        if (Math.abs(seconds) >= size) return relFmt.format(Math.round(seconds / size), unit);
      }
      return relFmt.format(Math.round(seconds), 'second');
    },
  };
}

export function I18nProvider({ language, children }: { language: string; children: ReactNode }) {
  const value = useMemo(() => createI18n(language), [language]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useI18n(): I18n {
  const ctx = useContext(Ctx);
  if (!ctx) throw new Error('I18nProvider missing');
  return ctx;
}
