import { useEffect, useRef, useState } from 'react';
import type { FilterValue } from '../api/types';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { getFilterWidget, registerFilterWidget, type FilterInlineProps, type FilterWidgetUi } from './registry';
import './widgets';

const DATE_PRESETS = ['today', 'last7', 'last30', 'thisMonth', 'thisYear', 'past', 'future'] as const;
const CUSTOM = '__custom';

/** Adds an inline control to a widget registered in widgets.tsx. */
function withInline(name: string, inline: Pick<FilterWidgetUi, 'Inline' | 'inlineFits'>) {
  const ui = getFilterWidget(name);
  if (ui) registerFilterWidget(name, { ...ui, ...inline });
}

/** Local text that is pushed after a pause and follows outside changes such as "Clear filters". */
function useDebounced(outside: string, push: (v: string) => void, delay = 400) {
  const [text, setText] = useState(outside);
  const pushed = useRef(outside);
  const timer = useRef<number | undefined>(undefined);
  useEffect(() => {
    if (outside !== pushed.current) {
      pushed.current = outside;
      setText(outside);
    }
  }, [outside]);
  useEffect(() => () => window.clearTimeout(timer.current), []);
  const flush = (v: string) => {
    window.clearTimeout(timer.current);
    if (v !== pushed.current) {
      pushed.current = v;
      push(v);
    }
  };
  const change = (v: string) => {
    setText(v);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => flush(v), delay);
  };
  return { text, change, flush };
}

function TextInline({ value, onChange, id, filter, label }: FilterInlineProps) {
  const { t } = useI18n();
  const op = value?.op ?? 'contains';
  const { text, change, flush } = useDebounced(value?.value ?? '', (v) => onChange(v.trim() ? { op, value: v.trim() } : undefined));
  return (
    <span className="finput">
      <Icon name="search" size={14} />
      <input
        id={id}
        className="input"
        type="search"
        value={text}
        placeholder={filter.placeholder ?? t('filter.searchField', { name: label })}
        onChange={(e) => change(e.target.value)}
        onBlur={() => flush(text)}
        onKeyDown={(e) => e.key === 'Enter' && flush(text)}
      />
    </span>
  );
}

function RangeInline({ value, onChange, id, label }: FilterInlineProps) {
  const { t } = useI18n();
  const commit = (key: 'min' | 'max', v: string) => {
    const next: FilterValue = { min: value?.min, max: value?.max, [key]: v === '' ? undefined : v };
    onChange(next.min === undefined && next.max === undefined ? undefined : next);
  };
  const min = useDebounced(value?.min === undefined ? '' : String(value.min), (v) => commit('min', v), 600);
  const max = useDebounced(value?.max === undefined ? '' : String(value.max), (v) => commit('max', v), 600);
  return (
    <span className="frange">
      {([['min', min], ['max', max]] as const).map(([key, s]) => [
        key === 'max' && (
          <span key="sep" className="frange-sep" aria-hidden>
            –
          </span>
        ),
        <input
          key={key}
          id={key === 'min' ? id : undefined}
          className="input"
          type="number"
          inputMode="decimal"
          placeholder={t(`filter.${key}`)}
          aria-label={`${label} ${t(`filter.${key}`)}`}
          value={s.text}
          onChange={(e) => s.change(e.target.value)}
          onBlur={() => s.flush(s.text)}
          onKeyDown={(e) => e.key === 'Enter' && s.flush(s.text)}
        />,
      ])}
    </span>
  );
}

function Select({ id, value, onChange, children }: { id: string; value: string; onChange: (v: string) => void; children: React.ReactNode }) {
  return (
    <select id={id} className={`input fsel${value ? ' is-set' : ''}`} value={value} onChange={(e) => onChange(e.target.value)}>
      {children}
    </select>
  );
}

withInline('text', {
  Inline: TextInline,
  inlineFits: (v) => !v?.op || ['contains', 'eq', 'starts'].includes(v.op),
});

withInline('range', { Inline: RangeInline });

withInline('boolean', {
  Inline: ({ field, value, onChange, id }) => {
    const { t } = useI18n();
    const l = field.config?.labels;
    return (
      <Select id={id} value={value?.is ?? ''} onChange={(is) => onChange(is ? { is: is as FilterValue['is'] } : undefined)}>
        <option value="">{t('filter.any')}</option>
        <option value="yes">{l?.yes || t('value.yes')}</option>
        <option value="no">{l?.no || t('value.no')}</option>
        <option value="empty">{l?.empty || t('filter.notSet')}</option>
      </Select>
    );
  },
});

withInline('presence', {
  Inline: ({ value, onChange, id }) => {
    const { t } = useI18n();
    return (
      <Select id={id} value={value?.is === 'empty' ? '' : value?.is ?? ''} onChange={(is) => onChange(is ? { is: is as FilterValue['is'] } : undefined)}>
        <option value="">{t('filter.any')}</option>
        <option value="yes">{t('filter.hasValue')}</option>
        <option value="no">{t('filter.noValue')}</option>
      </Select>
    );
  },
});

withInline('select', {
  Inline: ({ field, value, onChange, id }) => {
    const { t } = useI18n();
    return (
      <Select id={id} value={String(value?.values?.[0] ?? '')} onChange={(v) => onChange(v ? { values: [v] } : undefined)}>
        <option value="">{t('filter.any')}</option>
        {(field.config?.options ?? []).map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </Select>
    );
  },
  inlineFits: (v) => (v?.values?.length ?? 0) <= 1,
});

withInline('daterange', {
  Inline: ({ value, onChange, id, openEditor }) => {
    const { t } = useI18n();
    return (
      <Select id={id} value={value?.preset ?? ''} onChange={(p) => (p === CUSTOM ? openEditor() : onChange(p ? { preset: p } : undefined))}>
        <option value="">{t('filter.anyTime')}</option>
        {DATE_PRESETS.map((p) => (
          <option key={p} value={p}>
            {t(`filter.preset.${p}`)}
          </option>
        ))}
        <option value={CUSTOM}>{t('filter.customRange')}</option>
      </Select>
    );
  },
  inlineFits: (v) => !v?.from && !v?.to,
});
