import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import * as Popover from '@radix-ui/react-popover';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import type { ClassSchema, FieldSchema, FilterConfig, FilterState, FilterValue } from '../api/types';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { isActive } from '../listState';
import { getFilterWidget, type FilterContextInfo } from './registry';

interface Props {
  schema: ClassSchema;
  filters: FilterConfig[];
  value: FilterState;
  onChange: (field: string, value: FilterValue | undefined) => void;
  onClear: () => void;
  ctx: FilterContextInfo;
  /** Extra fields placed first, e.g. the free-text search. */
  leading?: ReactNode;
  /** Shows "Clear filters" even without active filters, e.g. while a search is set. */
  clearable?: boolean;
}

/** One row of labelled filter fields; simple widgets edit in place, the others open their editor. */
export function FilterBar({ schema, filters, value, onChange, onClear, ctx, leading, clearable }: Props) {
  const { t } = useI18n();
  const [extra, setExtra] = useState<string[]>([]);
  const [open, setOpen] = useState<string | null>(null);
  const fieldOf = (name: string): FieldSchema | undefined =>
    schema.fields[name] ?? schema.systemFields[name] ?? schema.filterFields?.[name];

  // filters that came in through a link or view but are not configured still need a field
  const configured = new Set(filters.map((f) => f.field));
  const adhoc: FilterConfig[] = Object.keys(value)
    .filter((name) => !configured.has(name) && fieldOf(name)?.filterWidgets?.length)
    .map((name) => ({ field: name, widget: fieldOf(name)!.filterWidgets![0] }));

  const all = [...filters, ...adhoc].filter((f) => fieldOf(f.field) && getFilterWidget(f.widget));
  const shown = all.filter((f) => !f.more || isActive(value[f.field]) || extra.includes(f.field));
  const hidden = all.filter((f) => !shown.includes(f));
  const activeCount = Object.keys(value).filter((k) => isActive(value[k])).length;

  return (
    <div className="filters" role="group" aria-label={t('filter.bar')}>
      {leading}
      {shown.map((f) => (
        <FilterField
          key={f.field}
          filter={f}
          field={fieldOf(f.field)!}
          value={value[f.field]}
          open={open === f.field}
          onOpenChange={(o) => setOpen(o ? f.field : null)}
          onChange={(v) => onChange(f.field, v)}
          ctx={ctx}
        />
      ))}
      <div className="filters-end">
        {hidden.length > 0 && (
          <Dropdown.Root>
            <Dropdown.Trigger className="btn btn-ghost btn-sm" aria-label={t('filter.more')} title={t('filter.more')}>
              <Icon name="plus" size={16} />
            </Dropdown.Trigger>
            <Dropdown.Portal>
              <Dropdown.Content className="menu menu-scroll" align="end" sideOffset={4}>
                {hidden.map((f) => (
                  <Dropdown.Item
                    key={f.field}
                    className="menu-item"
                    onSelect={() => {
                      setExtra((e) => [...e, f.field]);
                      const ui = getFilterWidget(f.widget);
                      // popover widgets open once the menu has closed and the field exists
                      if (!ui?.Inline) setTimeout(() => setOpen(f.field), 0);
                    }}
                  >
                    {f.label || fieldLabel(fieldOf(f.field)!)}
                  </Dropdown.Item>
                ))}
              </Dropdown.Content>
            </Dropdown.Portal>
          </Dropdown.Root>
        )}
        <button
          type="button"
          className="btn btn-ghost btn-sm"
          disabled={activeCount === 0 && !clearable}
          aria-label={t('filter.clear')}
          title={t('filter.clear')}
          onClick={() => {
            setExtra([]);
            onClear();
          }}
        >
          <Icon name="filterOff" size={16} />
        </button>
      </div>
    </div>
  );
}

/** Nested fields carry the item type, e.g. "Battery › Capacity", since titles repeat across types. */
export function fieldLabel(field: FieldSchema): string {
  return field.group ? `${field.group.split(' › ').pop()} › ${field.title}` : field.title;
}

function FilterField({
  filter,
  field,
  value,
  open,
  onOpenChange,
  onChange,
  ctx,
}: {
  filter: FilterConfig;
  field: FieldSchema;
  value: FilterValue | undefined;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onChange: (value: FilterValue | undefined) => void;
  ctx: FilterContextInfo;
}) {
  const { t } = useI18n();
  const id = useId();
  const widget = getFilterWidget(filter.widget)!;
  const [draft, setDraft] = useState<FilterValue>(value ?? {});
  const timer = useRef<number | undefined>(undefined);
  useEffect(() => {
    if (open) setDraft(value ?? {});
  }, [open]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => () => window.clearTimeout(timer.current), []);

  const active = isActive(value);
  const label = filter.label || fieldLabel(field);
  const Inline = widget.Inline && (widget.inlineFits?.(value) ?? true) ? widget.Inline : null;
  // filters apply as soon as they change; typing waits for a short pause
  const commit = (v: FilterValue) => {
    window.clearTimeout(timer.current);
    timer.current = undefined;
    const next = isActive(v) ? v : undefined;
    if (JSON.stringify(next ?? null) !== JSON.stringify(isActive(value) ? value : null)) onChange(next);
  };
  const change = (v: FilterValue) => {
    setDraft(v);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => commit(v), 350);
  };
  const apply = (v?: FilterValue) => {
    const next = v ?? draft;
    setDraft(next);
    commit(next);
    onOpenChange(false);
  };
  const openChange = (o: boolean) => {
    if (!o && timer.current !== undefined) commit(draft);
    onOpenChange(o);
  };

  return (
    <div className={`ffield ffield-${filter.widget}${active ? ' is-active' : ''}`}>
      <label className="ffield-label" htmlFor={id}>
        {label}
      </label>
      <Popover.Root open={open} onOpenChange={openChange}>
        <Popover.Anchor asChild>
          <div className="ffield-control">
            {Inline ? (
              <Inline
                field={field}
                filter={filter}
                value={value}
                onChange={onChange}
                id={id}
                label={label}
                openEditor={() => onOpenChange(true)}
                ctx={ctx}
              />
            ) : (
              <Popover.Trigger id={id} className={`input fselect${active ? ' is-set' : ''}`}>
                <span className="fselect-text">
                  {active && value ? <widget.Summary field={field} value={value} ctx={ctx} /> : filter.placeholder || t('filter.any')}
                </span>
                <Icon name="chevronDown" size={14} />
              </Popover.Trigger>
            )}
            {active && !Inline && (
              <button type="button" className="ffield-clear" aria-label={t('filter.remove', { name: label })} onClick={() => onChange(undefined)}>
                <Icon name="close" size={12} />
              </button>
            )}
          </div>
        </Popover.Anchor>
        <Popover.Portal>
          <Popover.Content className="popover" align="start" sideOffset={6} collisionPadding={12}>
            <div className="popover-title">{label}</div>
            <widget.Editor field={field} filter={filter} value={draft} onChange={change} onApply={apply} ctx={ctx} />
            <div className="popover-actions">
              <button type="button" className="btn-link" disabled={!isActive(draft)} onClick={() => change({})}>
                {t('filter.reset')}
              </button>
              <button type="button" className="btn btn-sm" onClick={() => apply()}>
                {t('filter.done')}
              </button>
            </div>
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>
    </div>
  );
}
