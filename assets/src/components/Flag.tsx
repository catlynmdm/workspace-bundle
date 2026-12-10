import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { bootstrap } from '../bootstrap';

/** The tones of the Catlyn icons; a language keeps the same one everywhere. */
const TONES = ['blue', 'teal', 'violet', 'amber', 'rose', 'green', 'cyan', 'slate'] as const;

function tone(code: string): string {
  let h = 0;
  for (const ch of code) h = (h * 31 + ch.charCodeAt(0)) % 997;
  return TONES[h % TONES.length];
}

/** Catlyn's language mark: the language code on a tinted badge (no flags, a language isn't a country). */
export function Flag({ locale }: { locale: string; size?: number }) {
  const lang = locale.split(/[_-]/)[0].toUpperCase();
  return <span className={`flag lang-mark tone-${tone(lang)}`} aria-hidden>{lang}</span>;
}

/** The locale as a badge, e.g. for table headers and chips. */
export function LocaleLabel({ locale }: { locale: string }) {
  const lang = locale.split(/[_-]/)[0].toUpperCase();
  return <span className={`lang-mark tone-${tone(lang)}`}>{locale.replace('_', '-').toUpperCase()}</span>;
}

export interface LocaleOption {
  value: string;
  label?: string;
  /** a locale to show the flag of; leave out for options such as "all languages" */
  locale?: string;
}

/** A select for languages that shows their flags. */
export function LocaleSelect({ value, onChange, label, locales, options, names, small, disabled }: {
  value: string;
  onChange: (value: string) => void;
  label: string;
  locales?: string[];
  options?: LocaleOption[];
  /** full names for the menu, e.g. { de: 'Deutsch' } */
  names?: Record<string, string>;
  small?: boolean;
  disabled?: boolean;
}) {
  const items: LocaleOption[] = options ?? (locales ?? bootstrap.locales).map((l) => ({ value: l, locale: l }));
  const current = items.find((o) => o.value === value) ?? { value, locale: value };
  const text = (o: LocaleOption) => o.label ?? (o.locale ? o.locale.toUpperCase() : o.value);
  return (
    <Dropdown.Root>
      <Dropdown.Trigger className={`locale-select${small ? ' is-small' : ''}`} aria-label={`${label}: ${text(current)}`} disabled={disabled}>
        {current.locale ? <Flag locale={current.locale} /> : <span>{text(current)}</span>}
        <svg width="10" height="10" viewBox="0 0 24 24" aria-hidden fill="none" stroke="currentColor" strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round">
          <path d="M6 9l6 6 6-6" />
        </svg>
      </Dropdown.Trigger>
      <Dropdown.Portal>
        <Dropdown.Content className="menu locale-menu" align="start" sideOffset={4}>
          <Dropdown.Label className="menu-label">{label}</Dropdown.Label>
          <Dropdown.RadioGroup value={value} onValueChange={onChange}>
            {items.map((o) => (
              <Dropdown.RadioItem key={o.value} value={o.value} className={`menu-item locale-item${o.value === value ? ' is-current' : ''}`}>
                {o.locale ? <LocaleLabel locale={o.locale} /> : <span className="flag flag-none" aria-hidden />}
                <span className="grow">{o.locale ? names?.[o.locale] : text(o)}</span>
              </Dropdown.RadioItem>
            ))}
          </Dropdown.RadioGroup>
        </Dropdown.Content>
      </Dropdown.Portal>
    </Dropdown.Root>
  );
}
