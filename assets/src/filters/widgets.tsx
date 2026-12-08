import { useMemo, useState } from 'react';
import type { FieldSchema, FilterValue } from '../api/types';
import { useRelationOptions, useUsers } from '../api/hooks';
import { optionLabel } from '../fields/registry';
import { useI18n } from '../i18n';
import { registerFilterWidget, type FilterEditorProps, type FilterSummaryProps } from './registry';

const DATE_PRESETS = ['today', 'last7', 'last30', 'thisMonth', 'thisYear', 'past', 'future'] as const;

function Segmented<T extends string>({
  options,
  value,
  onChange,
  label,
}: {
  options: { value: T | undefined; label: string }[];
  value: T | undefined;
  onChange: (v: T | undefined) => void;
  label: string;
}) {
  return (
    <div className="segmented" role="radiogroup" aria-label={label}>
      {options.map((o) => (
        <button
          key={o.value ?? 'any'}
          type="button"
          role="radio"
          aria-checked={value === o.value}
          className={value === o.value ? 'is-on' : undefined}
          onClick={() => onChange(o.value)}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

function CheckList({
  items,
  selected,
  onToggle,
  searchable,
  label,
}: {
  items: { value: string; label: string; depth?: number; hint?: string }[];
  selected: string[];
  onToggle: (value: string) => void;
  searchable?: boolean;
  label: string;
}) {
  const { t } = useI18n();
  const [q, setQ] = useState('');
  const shown = q ? items.filter((i) => i.label.toLowerCase().includes(q.toLowerCase())) : items;
  return (
    <div className="checklist">
      {searchable && items.length > 8 && (
        <input className="input" placeholder={t('filter.searchOptions')} value={q} onChange={(e) => setQ(e.target.value)} autoFocus />
      )}
      <div className="checklist-items" role="group" aria-label={label}>
        {shown.map((i) => (
          <label key={i.value} className="check" style={{ paddingLeft: 8 + (i.depth ?? 0) * 14 }} title={i.hint}>
            <input type="checkbox" checked={selected.includes(i.value)} onChange={() => onToggle(i.value)} />
            <span>{i.label}</span>
          </label>
        ))}
        {!shown.length && <div className="muted checklist-empty">{t('filter.noOptions')}</div>}
      </div>
    </div>
  );
}

const toggle = (list: (string | number)[] | undefined, v: string) => {
  const current = (list ?? []).map(String);
  return current.includes(v) ? current.filter((x) => x !== v) : [...current, v];
};

function listSummary(labels: string[]) {
  return labels.length > 2 ? `${labels.slice(0, 2).join(', ')} +${labels.length - 2}` : labels.join(', ');
}

/* text */
registerFilterWidget('text', {
  Editor: ({ value, onChange, onApply, filter }: FilterEditorProps) => {
    const { t } = useI18n();
    const op = value.op ?? 'contains';
    const needsValue = op !== 'empty' && op !== 'notEmpty';
    return (
      <div className="stack">
        <select className="input" value={op} onChange={(e) => onChange({ ...value, op: e.target.value as FilterValue['op'] })}>
          {(['contains', 'eq', 'starts', 'empty', 'notEmpty'] as const).map((o) => (
            <option key={o} value={o}>
              {t(`filter.op.${o}`)}
            </option>
          ))}
        </select>
        {needsValue && (
          <input
            className="input"
            autoFocus
            placeholder={filter.placeholder}
            value={value.value ?? ''}
            onChange={(e) => onChange({ ...value, op, value: e.target.value })}
            onKeyDown={(e) => e.key === 'Enter' && onApply()}
          />
        )}
      </div>
    );
  },
  Summary: ({ value }: FilterSummaryProps) => {
    const { t } = useI18n();
    if (value.op === 'empty' || value.op === 'notEmpty') return <>{t(`filter.op.${value.op}`)}</>;
    return <>{value.op === 'eq' ? `= ${value.value}` : `“${value.value}”`}</>;
  },
});

/* range */
registerFilterWidget('range', {
  Editor: ({ value, onChange, onApply }: FilterEditorProps) => {
    const { t } = useI18n();
    const set = (key: 'min' | 'max', v: string) => onChange({ ...value, [key]: v === '' ? undefined : v });
    return (
      <div className="range">
        <input
          className="input"
          type="number"
          inputMode="decimal"
          placeholder={t('filter.min')}
          aria-label={t('filter.min')}
          autoFocus
          value={value.min ?? ''}
          onChange={(e) => set('min', e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && onApply()}
        />
        <span className="muted">–</span>
        <input
          className="input"
          type="number"
          inputMode="decimal"
          placeholder={t('filter.max')}
          aria-label={t('filter.max')}
          value={value.max ?? ''}
          onChange={(e) => set('max', e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && onApply()}
        />
      </div>
    );
  },
  Summary: ({ value }: FilterSummaryProps) => {
    const { number } = useI18n();
    const f = (v: number | string | undefined) => (v === undefined || v === '' ? null : number(Number(v)));
    const min = f(value.min);
    const max = f(value.max);
    return <>{min && max ? `${min} – ${max}` : min ? `≥ ${min}` : `≤ ${max}`}</>;
  },
});

/* select / multiselect */
function OptionsEditor({ field, value, onChange, onApply, single }: FilterEditorProps & { single?: boolean }) {
  const options = field.config?.options ?? [];
  const selected = (value.values ?? []).map(String);
  if (single) {
    return (
      <div className="checklist-items" role="radiogroup" aria-label={field.title}>
        {options.map((o) => (
          <label key={o.value} className="check">
            <input
              type="radio"
              name={`f-${field.name}`}
              checked={selected[0] === o.value}
              onChange={() => onApply({ values: [o.value] })}
            />
            <span>{o.label}</span>
          </label>
        ))}
      </div>
    );
  }
  return (
    <CheckList
      label={field.title}
      searchable
      items={options}
      selected={selected}
      onToggle={(v) => onChange({ values: toggle(value.values, v) })}
    />
  );
}

function OptionsSummary({ field, value }: FilterSummaryProps) {
  return <>{listSummary((value.values ?? []).map((v) => optionLabel(field, String(v))))}</>;
}

registerFilterWidget('multiselect', { Editor: OptionsEditor, Summary: OptionsSummary });
registerFilterWidget('select', { Editor: (p) => <OptionsEditor {...p} single />, Summary: OptionsSummary });

/* boolean */
function booleanLabels(field: FieldSchema, t: ReturnType<typeof useI18n>['t']) {
  const l = field.config?.labels;
  return { yes: l?.yes || t('value.yes'), no: l?.no || t('value.no'), empty: l?.empty || t('filter.notSet') };
}

registerFilterWidget('boolean', {
  Editor: ({ field, value, onApply }: FilterEditorProps) => {
    const { t } = useI18n();
    const labels = booleanLabels(field, t);
    return (
      <Segmented
        label={field.title}
        value={value.is}
        onChange={(is) => onApply({ is })}
        options={[
          { value: undefined, label: t('filter.any') },
          { value: 'yes', label: labels.yes },
          { value: 'no', label: labels.no },
          { value: 'empty', label: labels.empty },
        ]}
      />
    );
  },
  Summary: ({ field, value }: FilterSummaryProps) => {
    const { t } = useI18n();
    return <>{value.is ? booleanLabels(field, t)[value.is] : ''}</>;
  },
});

/* presence */
registerFilterWidget('presence', {
  Editor: ({ field, value, onApply }: FilterEditorProps) => {
    const { t } = useI18n();
    return (
      <Segmented
        label={field.title}
        value={value.is === 'empty' ? undefined : value.is}
        onChange={(is) => onApply({ is })}
        options={[
          { value: undefined, label: t('filter.any') },
          { value: 'yes', label: t('filter.hasValue') },
          { value: 'no', label: t('filter.noValue') },
        ]}
      />
    );
  },
  Summary: ({ value }: FilterSummaryProps) => {
    const { t } = useI18n();
    return <>{value.is === 'yes' ? t('filter.hasValue') : t('filter.noValue')}</>;
  },
});

/* daterange */
registerFilterWidget('daterange', {
  Editor: ({ value, onChange, onApply }: FilterEditorProps) => {
    const { t } = useI18n();
    return (
      <div className="stack">
        <div className="presets">
          {DATE_PRESETS.map((p) => (
            <button
              key={p}
              type="button"
              className={`preset${value.preset === p ? ' is-on' : ''}`}
              onClick={() => onApply({ preset: p })}
            >
              {t(`filter.preset.${p}`)}
            </button>
          ))}
        </div>
        <div className="range">
          <input
            className="input"
            type="date"
            aria-label={t('filter.from')}
            value={value.preset ? '' : value.from ?? ''}
            onChange={(e) => onChange({ from: e.target.value || undefined, to: value.preset ? undefined : value.to })}
          />
          <span className="muted">–</span>
          <input
            className="input"
            type="date"
            aria-label={t('filter.to')}
            value={value.preset ? '' : value.to ?? ''}
            onChange={(e) => onChange({ from: value.preset ? undefined : value.from, to: e.target.value || undefined })}
          />
        </div>
      </div>
    );
  },
  Summary: ({ value }: FilterSummaryProps) => {
    const { t, date } = useI18n();
    if (value.preset) return <>{t(`filter.preset.${value.preset}` as never)}</>;
    const f = (v?: string) => (v ? date(v) : null);
    const from = f(value.from);
    const to = f(value.to);
    return <>{from && to ? `${from} – ${to}` : from ? `≥ ${from}` : `≤ ${to}`}</>;
  },
});

/* relation */
registerFilterWidget('relation', {
  Editor: ({ field, value, onChange, ctx }: FilterEditorProps) => {
    const { t } = useI18n();
    const [q, setQ] = useState('');
    const selectedIds = (value.values ?? []).map(Number);
    const search = useRelationOptions(ctx.className, field.name, ctx.locale, { q });
    const chosen = useRelationOptions(ctx.className, field.name, ctx.locale, { ids: selectedIds });
    const items = useMemo(() => {
      const map = new Map((search.data ?? []).map((o) => [o.id, o]));
      // keep selected entries visible even when the search no longer finds them
      (selectedIds.length ? chosen.data ?? [] : []).forEach((o) => map.has(o.id) || map.set(o.id, o));
      return [...map.values()].map((o) => ({ value: String(o.id), label: o.label, depth: q ? 0 : Math.max(0, o.depth - 1), hint: o.path }));
    }, [search.data, chosen.data, selectedIds.length, q]);
    return (
      <div className="stack">
        <input
          className="input"
          autoFocus
          placeholder={t('filter.searchOptions')}
          value={q}
          onChange={(e) => setQ(e.target.value)}
        />
        <CheckList label={field.title} items={items} selected={selectedIds.map(String)} onToggle={(v) => onChange({ values: toggle(value.values, v).map(Number) })} />
      </div>
    );
  },
  Summary: ({ field, value, ctx }: FilterSummaryProps) => {
    const ids = (value.values ?? []).map(Number);
    const { data } = useRelationOptions(ctx.className, field.name, ctx.locale, { ids });
    const labels = ids.map((id) => data?.find((o) => o.id === id)?.label ?? `#${id}`);
    return <>{listSummary(labels)}</>;
  },
});

/* user */
registerFilterWidget('user', {
  Editor: ({ field, value, onChange }: FilterEditorProps) => {
    const { data } = useUsers();
    return (
      <CheckList
        label={field.title}
        searchable
        items={(data ?? []).map((u) => ({ value: String(u.id), label: u.name }))}
        selected={(value.values ?? []).map(String)}
        onToggle={(v) => onChange({ values: toggle(value.values, v).map(Number) })}
      />
    );
  },
  Summary: ({ value }: FilterSummaryProps) => {
    const { data } = useUsers();
    return <>{listSummary((value.values ?? []).map((id) => data?.find((u) => u.id === Number(id))?.name ?? `#${id}`))}</>;
  },
});
