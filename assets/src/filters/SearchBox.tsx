import { useEffect, useRef, useState } from 'react';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';

/** Debounced search input bound to the "q" URL value. */
export function SearchBox({ value, onChange, placeholder, id }: { value: string; onChange: (q: string) => void; placeholder: string; id?: string }) {
  const { t } = useI18n();
  const [text, setText] = useState(value);
  const timer = useRef<number | undefined>(undefined);

  useEffect(() => setText(value), [value]);

  const push = (next: string) => {
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => next.trim() !== value && onChange(next.trim()), 350);
  };

  return (
    <div className="searchbox">
      <Icon name="search" size={14} className="searchbox-icon" aria-hidden />
      <input
        id={id}
        className="input"
        type="search"
        aria-label={id ? undefined : t('search.label')}
        placeholder={placeholder}
        value={text}
        onChange={(e) => {
          setText(e.target.value);
          push(e.target.value);
        }}
        onKeyDown={(e) => {
          if (e.key === 'Enter') {
            window.clearTimeout(timer.current);
            onChange(text.trim());
          }
        }}
      />
    </div>
  );
}
