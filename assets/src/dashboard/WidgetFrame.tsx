import { useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { useClassSchema } from '../api/hooks';
import type { ClassSummary, DashboardRange, DashboardWidget, DashboardWidgetType } from '../api/types';
import { useI18n, type I18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { getDashboardWidget } from './registry';
import { Icon } from '../layout/icons';

const OPTION_LABELS: Record<string, MessageKey> = {
  categoryField: 'dashboard.option.categoryField',
  imageField: 'dashboard.option.imageField',
  threshold: 'dashboard.option.threshold',
  limit: 'dashboard.option.limit',
};

export const RANGES: DashboardRange[] = ['today', '7d', '30d', '90d', 'all', 'custom'];

export function rangeLabel(widget: Pick<DashboardWidget, 'range' | 'from' | 'to'>, i18n: I18n): string {
  if (widget.range !== 'custom') return i18n.t(`dashboard.range.${widget.range}`);
  const fmt = (d: string | null) => (d ? i18n.date(`${d}T00:00:00`) : '…');
  return `${fmt(widget.from)} – ${fmt(widget.to)}`;
}

interface Props {
  widget: DashboardWidget;
  type: DashboardWidgetType | undefined;
  classes: ClassSummary[];
  locale: string;
  channel: string | null;
  index: number;
  count: number;
  onChange: (widget: DashboardWidget) => void;
  onMove: (delta: number) => void;
  onRemove: () => void;
}

export function WidgetFrame({ widget, type, classes, locale, channel, index, count, onChange, onMove, onRemove }: Props) {
  const i18n = useI18n();
  const { t } = i18n;
  const def = getDashboardWidget(widget.type);
  const cls = classes.find((c) => c.name === widget.class);
  const title = widget.title || def?.title(i18n) || widget.type;
  const Body = def?.component;
  const titleId = `widget-${widget.id}`;

  return (
    <section className="widget" data-size={widget.size} aria-labelledby={titleId}>
      <header className="widget-head">
        <div className="widget-heading">
          <h2 id={titleId}>{title}</h2>
          <span className="widget-scope">
            {type?.class !== false && (cls?.title ?? widget.class ?? t('dashboard.noClass'))}
            {type?.class !== false && ' · '}
            {rangeLabel(widget, i18n)}
          </span>
        </div>
        <Settings widget={widget} type={type} classes={classes} onChange={onChange} />
        <Dropdown.Root>
          <Dropdown.Trigger className="icon-btn" aria-label={t('dashboard.widgetMenu', { name: title })}>
            <Icon name="more" size={18} />
          </Dropdown.Trigger>
          <Dropdown.Portal>
            <Dropdown.Content className="menu" align="end" sideOffset={6}>
              <Dropdown.Item className="menu-item" disabled={index === 0} onSelect={() => onMove(-1)}>
                {t('dashboard.moveUp')}
              </Dropdown.Item>
              <Dropdown.Item className="menu-item" disabled={index === count - 1} onSelect={() => onMove(1)}>
                {t('dashboard.moveDown')}
              </Dropdown.Item>
              <Dropdown.Separator className="menu-sep" />
              <Dropdown.Label className="menu-label">{t('dashboard.size')}</Dropdown.Label>
              {([1, 2, 3] as const).map((size) => (
                <Dropdown.CheckboxItem
                  key={size}
                  className="menu-item"
                  checked={widget.size === size}
                  onSelect={() => onChange({ ...widget, size })}
                >
                  {t(`dashboard.size.${size}`)}
                </Dropdown.CheckboxItem>
              ))}
              <Dropdown.Separator className="menu-sep" />
              <Dropdown.Item className="menu-item menu-danger" onSelect={onRemove}>
                {t('dashboard.remove')}
              </Dropdown.Item>
            </Dropdown.Content>
          </Dropdown.Portal>
        </Dropdown.Root>
      </header>
      <div className="widget-body">
        {!Body ? (
          <p className="muted">{t('dashboard.noComponent', { type: widget.type })}</p>
        ) : type?.class !== false && !widget.class ? (
          <p className="muted">{t('dashboard.pickClass')}</p>
        ) : (
          <Body
            widget={widget}
            locale={locale}
            channel={channel}
            onOptionsChange={(options) => onChange({ ...widget, options })}
          />
        )}
      </div>
    </section>
  );
}

/** Scope and options of one widget. Options are edited generically from the type's defaults. */
function Settings({ widget, type, classes, onChange }: Pick<Props, 'widget' | 'type' | 'classes' | 'onChange'>) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(widget);
  const schema = useClassSchema(open ? draft.class ?? undefined : undefined);
  const fields = Object.values(schema.data?.schema.fields ?? {});
  const set = (patch: Partial<DashboardWidget>) => setDraft((d) => ({ ...d, ...patch }));
  const setOption = (key: string, value: unknown) => setDraft((d) => ({ ...d, options: { ...d.options, [key]: value } }));

  const optionInput = (key: string, fallback: unknown) => {
    const value = draft.options[key] ?? fallback;
    const fieldSelect = (match: (type: string) => boolean) => (
      <select className="input" value={(value as string) ?? ''} onChange={(e) => setOption(key, e.target.value || null)}>
        <option value="">{t('dashboard.option.auto')}</option>
        {fields
          .filter((f) => match(f.type) && !f.localized)
          .map((f) => (
            <option key={f.name} value={f.name}>
              {f.title}
            </option>
          ))}
      </select>
    );
    if (key === 'categoryField') return fieldSelect((tp) => /relation/i.test(tp));
    if (key === 'imageField') return fieldSelect((tp) => tp === 'image' || tp === 'hotspotimage');
    if (typeof fallback === 'number') {
      return <input className="input" type="number" value={Number(value)} onChange={(e) => setOption(key, Number(e.target.value))} />;
    }
    return null;
  };
  const editable = Object.entries(type?.options ?? {}).filter(([key, fallback]) => key !== 'view' && optionInput(key, fallback));

  return (
    <Popover.Root
      open={open}
      onOpenChange={(next) => {
        if (next) setDraft(widget);
        setOpen(next);
      }}
    >
      <Popover.Trigger className="icon-btn" aria-label={t('dashboard.settings')}>
        <Icon name="settings" size={17} />
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content className="popover widget-settings" align="end" sideOffset={6}>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              onChange(draft);
              setOpen(false);
            }}
          >
            <label className="field">
              <span className="field-label">{t('dashboard.widgetTitle')}</span>
              <input className="input" value={draft.title ?? ''} placeholder={t('dashboard.titlePlaceholder')} onChange={(e) => set({ title: e.target.value || null })} />
            </label>
            {type?.class !== false && (
              <label className="field">
                <span className="field-label">{t('dashboard.class')}</span>
                <select className="input" value={draft.class ?? ''} onChange={(e) => set({ class: e.target.value || null, options: { ...type?.options } })}>
                  <option value="">—</option>
                  {classes.map((c) => (
                    <option key={c.name} value={c.name}>
                      {c.title}
                    </option>
                  ))}
                </select>
              </label>
            )}
            <label className="field">
              <span className="field-label">{t('dashboard.rangeLabel')}</span>
              <select className="input" value={draft.range} onChange={(e) => set({ range: e.target.value as DashboardRange })}>
                {RANGES.map((r) => (
                  <option key={r} value={r}>
                    {t(`dashboard.range.${r}`)}
                  </option>
                ))}
              </select>
            </label>
            {draft.range === 'custom' && (
              <div className="field-pair">
                <label className="field">
                  <span className="field-label">{t('dashboard.from')}</span>
                  <input className="input" type="date" value={draft.from ?? ''} onChange={(e) => set({ from: e.target.value || null })} />
                </label>
                <label className="field">
                  <span className="field-label">{t('dashboard.to')}</span>
                  <input className="input" type="date" value={draft.to ?? ''} min={draft.from ?? undefined} onChange={(e) => set({ to: e.target.value || null })} />
                </label>
              </div>
            )}
            {editable.map(([key, fallback]) => (
              <label key={key} className="field">
                <span className="field-label">{OPTION_LABELS[key] ? t(OPTION_LABELS[key]) : key}</span>
                {optionInput(key, fallback)}
              </label>
            ))}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={() => setOpen(false)}>
                {t('common.cancel')}
              </button>
              <button type="submit" className="btn btn-primary">
                {t('dashboard.apply')}
              </button>
            </div>
          </form>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}
