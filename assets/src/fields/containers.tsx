import { useState, type ReactNode } from 'react';
import type { FieldSchema, LayoutNode } from '../api/types';
import { api } from '../api/client';
import type { I18n } from '../i18n';
import { Empty, getFieldTypeUi, isEmpty, registerFieldType, type EditorProps, type ViewProps } from './registry';

/*
 * Views and editors for fields that hold other fields: object bricks, field collections,
 * blocks and the classification store. Inner fields use the normal registered types.
 */

interface Item {
  type?: string;
  index?: number;
  values: Record<string, unknown>;
}
interface ItemType {
  type: string;
  title: string;
  layout: LayoutNode[];
  fields: Record<string, FieldSchema>;
}
interface CsKey {
  id: number;
  field: FieldSchema;
  value: unknown;
}
interface CsGroup {
  id: number;
  name: string;
  title: string;
  keys: CsKey[];
}
interface CsValue {
  groups: CsGroup[];
  available: { id: number; name: string; title: string }[];
}

// PHP sends an empty object as []
const valuesOf = (item: Item): Record<string, unknown> => (Array.isArray(item.values) ? {} : item.values ?? {});
const itemsOf = (value: unknown): Item[] => ((value as { items?: Item[] } | null)?.items ?? []);

/** Field names in layout order, with the panel title they sit under when there are several panels. */
function ordered(layout: LayoutNode[], fields: Record<string, FieldSchema>): { title: string | null; names: string[] }[] {
  const groups: { title: string | null; names: string[] }[] = [];
  const visit = (nodes: LayoutNode[], title: string | null) => {
    for (const node of nodes) {
      if (node.kind === 'field' && node.field && fields[node.field] && !fields[node.field].invisible) {
        let last = groups[groups.length - 1];
        if (!last || last.title !== title) groups.push((last = { title, names: [] }));
        last.names.push(node.field);
      } else if (node.children) {
        visit(node.children, node.kind === 'panel' || node.kind === 'fieldset' ? node.title ?? title : title);
      }
    }
  };
  visit(layout, null);
  // a single panel title just repeats the item title
  if (groups.length === 1) groups[0].title = null;
  return groups;
}

interface InnerProps {
  idPrefix: string;
  fields: Record<string, FieldSchema>;
  layout?: LayoutNode[];
  values: Record<string, unknown>;
  editing: boolean;
  className: string;
  locale: string;
  i18n: I18n;
  onChange?: (name: string, value: unknown) => void;
}

/** A small form for the fields of one item; read-only or editable. */
function InnerFields({ idPrefix, fields, layout, values, editing, className, locale, i18n, onChange }: InnerProps) {
  const sections = layout ? ordered(layout, fields) : [{ title: null, names: Object.keys(fields) }];
  return (
    <>
      {sections.map((section, s) => (
        <div key={s} className="inner-section">
          {section.title && <div className="inner-title">{section.title}</div>}
          <div className="inner-fields">
            {section.names.map((name) => {
              const field = fields[name];
              const ui = getFieldTypeUi(field.type);
              const id = `${idPrefix}-${name}`;
              const canEdit = editing && !!onChange && !!ui?.editor && field.supported !== false && !field.noteditable && field.capabilities?.editable !== false;
              const value = values[name];
              const wide = typeof ui?.wide === 'function' ? ui.wide(field) : !!ui?.wide;
              return (
                <div key={name} className={`inner-field${wide ? ' is-wide' : ''}`}>
                  <label className="inner-label" htmlFor={canEdit ? id : undefined}>
                    {field.title}
                    {field.mandatory && <span className="badge badge-req">{i18n.t('detail.req')}</span>}
                    {field.localized && <span className="badge badge-locale">{locale.toUpperCase()}</span>}
                  </label>
                  <div className="inner-value">
                    {canEdit
                      ? ui!.editor!({ id, value, field, i18n, className, locale, onChange: (v) => onChange!(name, v) })
                      : ui?.view
                        ? ui.view({ value, field, i18n, className, locale })
                        : (ui?.isEmpty ?? isEmpty)(value)
                          ? <Empty i18n={i18n} />
                          : <span className="view-text">{String(value)}</span>}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      ))}
    </>
  );
}

function ItemCard({
  title,
  actions,
  children,
  counter,
  collapsible,
}: {
  title: string;
  actions?: ReactNode;
  children: ReactNode;
  /** e.g. "3 / 5" filled keys of a classification group */
  counter?: string;
  collapsible?: boolean;
}) {
  const [open, setOpen] = useState(true);
  const head = (
    <>
      {collapsible && <span className={`item-caret${open ? ' is-open' : ''}`} aria-hidden />}
      <span className="item-title">{title}</span>
      {counter && <span className="item-counter">{counter}</span>}
    </>
  );
  return (
    <section className={`item-card${open ? '' : ' is-collapsed'}`}>
      <header className="item-head">
        {collapsible ? (
          <button type="button" className="item-toggle" aria-expanded={open} onClick={() => setOpen(!open)}>
            {head}
          </button>
        ) : (
          head
        )}
        {actions && <span className="item-actions">{actions}</span>}
      </header>
      {open && <div className="item-body">{children}</div>}
    </section>
  );
}

function filledKeys(g: CsGroup): string {
  const filled = g.keys.filter((k) => !(getFieldTypeUi(k.field.type)?.isEmpty ?? isEmpty)(k.value)).length;
  return `${filled} / ${g.keys.length}`;
}

function IconButton({ label, onClick, children, disabled, danger }: { label: string; onClick: () => void; children: ReactNode; disabled?: boolean; danger?: boolean }) {
  return (
    <button type="button" className={`icon-btn${danger ? ' icon-danger' : ''}`} aria-label={label} title={label} disabled={disabled} onClick={onClick}>
      {children}
    </button>
  );
}

/* ---- object bricks ---- */

function bricksConfig(field: FieldSchema): ItemType[] {
  return (field.config?.types as ItemType[] | undefined) ?? [];
}

function BricksView({ value, field, i18n, className, locale }: ViewProps) {
  const types = bricksConfig(field);
  const items = itemsOf(value);
  if (!items.length) return <Empty i18n={i18n} />;
  return (
    <div className="items">
      {items.map((item) => {
        const type = types.find((t) => t.type === item.type);
        return type ? (
          <ItemCard key={item.type} title={type.title}>
            <InnerFields idPrefix={`${field.name}-${item.type}`} fields={type.fields} layout={type.layout} values={valuesOf(item)} editing={false} className={className} locale={locale} i18n={i18n} />
          </ItemCard>
        ) : null;
      })}
    </div>
  );
}

function BricksEditor({ id, value, field, i18n, className, locale, onChange }: EditorProps) {
  const { t } = i18n;
  const types = bricksConfig(field);
  const items = itemsOf(value);
  const missing = types.filter((tp) => !items.some((i) => i.type === tp.type));
  const set = (next: Item[]) => onChange({ items: next });

  return (
    <div className="items">
      {items.map((item, i) => {
        const type = types.find((tp) => tp.type === item.type);
        if (!type) return null;
        return (
          <ItemCard
            key={item.type}
            title={type.title}
            actions={
              <IconButton label={t('container.removeNamed', { name: type.title })} danger onClick={() => set(items.filter((_, j) => j !== i))}>
                ×
              </IconButton>
            }
          >
            <InnerFields
              idPrefix={`${id}-${item.type}`}
              fields={type.fields}
              layout={type.layout}
              values={valuesOf(item)}
              editing
              className={className}
              locale={locale}
              i18n={i18n}
              onChange={(name, v) => set(items.map((x, j) => (j === i ? { ...x, values: { ...valuesOf(x), [name]: v } } : x)))}
            />
          </ItemCard>
        );
      })}
      {missing.length > 0 && (
        <AddSelect
          label={t('container.addBrick')}
          options={missing.map((tp) => ({ value: tp.type, label: tp.title }))}
          onAdd={(type) => set([...items, { type, values: {} }])}
        />
      )}
    </div>
  );
}

function AddSelect({ label, options, onAdd, disabled }: { label: string; options: { value: string; label: string }[]; onAdd: (value: string) => void; disabled?: boolean }) {
  if (options.length === 1) {
    return (
      <button type="button" className="btn btn-sm item-add" disabled={disabled} onClick={() => onAdd(options[0].value)}>
        + {label}: {options[0].label}
      </button>
    );
  }
  return (
    <select className="input item-add" aria-label={label} value="" disabled={disabled} onChange={(e) => e.target.value && onAdd(e.target.value)}>
      <option value="">+ {label}</option>
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  );
}

/* ---- field collections and blocks: ordered lists ---- */

interface ListShape {
  types: ItemType[];
  maxItems: number | null;
  typed: boolean;
}

function listShape(field: FieldSchema): ListShape {
  const config = field.config ?? {};
  if (field.type === 'block') {
    return {
      types: [{ type: '', title: field.title, layout: (config.layout as LayoutNode[]) ?? [], fields: (config.fields as Record<string, FieldSchema>) ?? {} }],
      maxItems: (config.maxItems as number | null) ?? null,
      typed: false,
    };
  }
  return { types: (config.types as ItemType[]) ?? [], maxItems: (config.maxItems as number | null) ?? null, typed: true };
}

function ListView({ value, field, i18n, className, locale }: ViewProps) {
  const shape = listShape(field);
  const items = itemsOf(value);
  if (!items.length) return <Empty i18n={i18n} />;
  return (
    <div className="items">
      {items.map((item, i) => {
        const type = shape.typed ? shape.types.find((tp) => tp.type === item.type) : shape.types[0];
        return type ? (
          <ItemCard key={i} title={shape.typed ? `${i + 1}. ${type.title}` : `#${i + 1}`}>
            <InnerFields idPrefix={`${field.name}-${i}`} fields={type.fields} layout={type.layout} values={valuesOf(item)} editing={false} className={className} locale={locale} i18n={i18n} />
          </ItemCard>
        ) : null;
      })}
    </div>
  );
}

function ListEditor({ id, value, field, i18n, className, locale, onChange }: EditorProps) {
  const { t } = i18n;
  const shape = listShape(field);
  const items = itemsOf(value);
  const set = (next: Item[]) => onChange({ items: next });
  const move = (i: number, delta: number) => {
    const next = [...items];
    const [item] = next.splice(i, 1);
    next.splice(i + delta, 0, item);
    set(next);
  };
  const full = shape.maxItems !== null && items.length >= shape.maxItems;

  return (
    <div className="items">
      {items.map((item, i) => {
        const type = shape.typed ? shape.types.find((tp) => tp.type === item.type) : shape.types[0];
        if (!type) return null;
        const title = shape.typed ? `${i + 1}. ${type.title}` : `#${i + 1}`;
        return (
          <ItemCard
            // existing items keep their server index as identity; new ones use their position
            key={item.index !== undefined ? `i${item.index}` : `n${i}`}
            title={title}
            actions={
              <>
                <IconButton label={t('container.moveUp', { name: title })} disabled={i === 0} onClick={() => move(i, -1)}>
                  ↑
                </IconButton>
                <IconButton label={t('container.moveDown', { name: title })} disabled={i === items.length - 1} onClick={() => move(i, 1)}>
                  ↓
                </IconButton>
                <IconButton label={t('container.removeNamed', { name: title })} danger onClick={() => set(items.filter((_, j) => j !== i))}>
                  ×
                </IconButton>
              </>
            }
          >
            <InnerFields
              idPrefix={`${id}-${i}`}
              fields={type.fields}
              layout={type.layout}
              values={valuesOf(item)}
              editing
              className={className}
              locale={locale}
              i18n={i18n}
              onChange={(name, v) => set(items.map((x, j) => (j === i ? { ...x, values: { ...valuesOf(x), [name]: v } } : x)))}
            />
          </ItemCard>
        );
      })}
      <AddSelect
        label={t('container.addItem')}
        disabled={full}
        options={shape.types.map((tp) => ({ value: tp.type, label: tp.title }))}
        onAdd={(type) => set([...items, shape.typed ? { type, values: {} } : { values: {} }])}
      />
      {full && <span className="muted">{t('container.max', { count: shape.maxItems! })}</span>}
    </div>
  );
}

/* ---- classification store ---- */

function csOf(value: unknown): CsValue {
  const v = (value ?? {}) as Partial<CsValue>;
  return { groups: v.groups ?? [], available: v.available ?? [] };
}

function CsView({ value, field, i18n, className, locale }: ViewProps) {
  const { groups } = csOf(value);
  if (!groups.length) return <Empty i18n={i18n} />;
  return (
    <div className="items">
      {groups.map((g) => (
        <ItemCard key={g.id} title={g.title} counter={filledKeys(g)} collapsible>
          <InnerFields
            idPrefix={`${field.name}-${g.id}`}
            fields={Object.fromEntries(g.keys.map((k) => [String(k.id), k.field]))}
            values={Object.fromEntries(g.keys.map((k) => [String(k.id), k.value]))}
            editing={false}
            className={className}
            locale={locale}
            i18n={i18n}
          />
        </ItemCard>
      ))}
    </div>
  );
}

function CsEditor({ id, value, field, i18n, className, locale, onChange }: EditorProps) {
  const { t } = i18n;
  const cs = csOf(value);
  const [adding, setAdding] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const set = (groups: CsGroup[]) => onChange({ ...cs, groups });
  const unused = cs.available.filter((a) => !cs.groups.some((g) => g.id === a.id));

  const add = async (groupId: string) => {
    setAdding(true);
    setError(null);
    try {
      const { group } = await api<{ group: CsGroup }>(
        `/classes/${encodeURIComponent(className)}/classificationstore/${encodeURIComponent(field.name)}/groups/${groupId}`,
        { query: { locale } },
      );
      set([...cs.groups, group]);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setAdding(false);
    }
  };

  return (
    <div className="items">
      {cs.groups.map((g, i) => (
        <ItemCard
          key={g.id}
          title={g.title}
          counter={filledKeys(g)}
          collapsible
          actions={
            <IconButton label={t('container.removeNamed', { name: g.title })} danger onClick={() => set(cs.groups.filter((_, j) => j !== i))}>
              ×
            </IconButton>
          }
        >
          <InnerFields
            idPrefix={`${id}-${g.id}`}
            fields={Object.fromEntries(g.keys.map((k) => [String(k.id), k.field]))}
            values={Object.fromEntries(g.keys.map((k) => [String(k.id), k.value]))}
            editing
            className={className}
            locale={locale}
            i18n={i18n}
            onChange={(keyId, v) =>
              set(cs.groups.map((x, j) => (j === i ? { ...x, keys: x.keys.map((k) => (String(k.id) === keyId ? { ...k, value: v } : k)) } : x)))
            }
          />
        </ItemCard>
      ))}
      {unused.length > 0 && (
        <AddSelect label={t('container.addGroup')} disabled={adding} options={unused.map((a) => ({ value: String(a.id), label: a.title }))} onAdd={add} />
      )}
      {error && <div className="field-error">{error}</div>}
    </div>
  );
}

registerFieldType('objectbricks', { wide: true, isEmpty: (v) => !itemsOf(v).length, view: BricksView, editor: BricksEditor });
registerFieldType(['fieldcollections', 'block'], { wide: true, isEmpty: (v) => !itemsOf(v).length, view: ListView, editor: ListEditor });
registerFieldType('classificationstore', { wide: true, isEmpty: (v) => !csOf(v).groups.length, view: CsView, editor: CsEditor });
