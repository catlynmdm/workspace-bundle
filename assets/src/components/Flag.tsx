import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { bootstrap } from '../bootstrap';

/**
 * Language flags, the ones the classic admin shows. The server picks the file for each
 * language it knows (bootstrap.flags); others fall back to the flag of the region part
 * ("de_CH" → ch) or to the language code itself.
 */
const BASE = '/bundles/catlynadmin/img/flags';

export function flagUrl(locale: string): string {
  const known = bootstrap.flags?.[locale];
  if (known) return known;
  const [lang, region] = locale.toLowerCase().split(/[_-]/);
  return `${BASE}/countries/${encodeURIComponent(region ?? (lang === 'en' ? 'gb' : lang))}.svg`;
}

export function Flag({ locale, size = 16 }: { locale: string; size?: number }) {
  return (
    <img
      className="flag"
      src={flagUrl(locale)}
      alt=""
      width={size}
      height={Math.round(size * 0.75)}
      onError={(e) => {
        const img = e.currentTarget;
        if (!img.src.endsWith('_unknown.svg')) img.src = `${BASE}/countries/_unknown.svg`;
      }}
    />
  );
}

/** Flag and code, e.g. for table headers and chips. */
export function LocaleLabel({ locale }: { locale: string }) {
  return (
    <span className="locale-label">
      <Flag locale={locale} />
      {locale.toUpperCase()}
    </span>
  );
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
        {current.locale && <Flag locale={current.locale} />}
        <span>{text(current)}</span>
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
                {o.locale ? <Flag locale={o.locale} /> : <span className="flag flag-none" aria-hidden />}
                <span className="grow">{o.locale && names?.[o.locale] ? names[o.locale] : text(o)}</span>
                {o.locale && names?.[o.locale] && <span className="muted small">{o.locale.toUpperCase()}</span>}
              </Dropdown.RadioItem>
            ))}
          </Dropdown.RadioGroup>
        </Dropdown.Content>
      </Dropdown.Portal>
    </Dropdown.Root>
  );
}
