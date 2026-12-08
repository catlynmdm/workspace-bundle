import { useEffect, useMemo, useState } from 'react';
import { Link, useParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { useClassSchema, useResetConfig, useSaveConfig } from '../api/hooks';
import type { ClassConfig, ClassSchema, FieldSchema, FilterConfig, GridColumnConfig } from '../api/types';
import { useI18n } from '../i18n';
import { ErrorState } from '../components/States';
import { listSections } from '../detail/sections';
import { CompletenessTab } from './CompletenessTab';
import { fieldLabel } from '../filters/FilterBar';

const RENDERERS = ['badge', 'chip', 'mono', 'two-line', 'thumbnail', 'relative'];
type Tab = 'grid' | 'filters' | 'search' | 'detail' | 'completeness';
type Draft = Omit<ClassConfig, 'isDefault'>;

function move<T>(list: T[], i: number, dir: -1 | 1): T[] {
  const j = i + dir;
  if (j < 0 || j >= list.length) return list;
  const next = [...list];
  [next[i], next[j]] = [next[j], next[i]];
  return next;
}

function slug(label: string, taken: string[]): string {
  const base = label.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'group';
  let id = base;
  for (let n = 2; taken.includes(id); n++) id = `${base}-${n}`;
  return id;
}

function MoveButtons({ index, length, onMove, onRemove, name }: { index: number; length: number; onMove: (d: -1 | 1) => void; onRemove: () => void; name: string }) {
  const { t } = useI18n();
  return (
    <span className="row-actions">
      <button type="button" className="icon-btn" aria-label={t('columns.up', { name })} disabled={index === 0} onClick={() => onMove(-1)}>
        ↑
      </button>
      <button type="button" className="icon-btn" aria-label={t('columns.down', { name })} disabled={index === length - 1} onClick={() => onMove(1)}>
        ↓
      </button>
      <button type="button" className="icon-btn icon-danger" aria-label={t('settings.remove', { name })} onClick={onRemove}>
        ×
      </button>
    </span>
  );
}

export function ClassSettingsPage() {
  const { className = '' } = useParams();
  const { t } = useI18n();
  const query = useClassSchema(className);
  const save = useSaveConfig(className);
  const reset = useResetConfig(className);
  const [tab, setTab] = useState<Tab>('grid');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [saved, setSaved] = useState(false);
  const [confirmReset, setConfirmReset] = useState(false);

  const original = useMemo<Draft | null>(() => {
    if (!query.data) return null;
    const { isDefault: _ignored, ...rest } = query.data.config;
    return rest;
  }, [query.data]);
  useEffect(() => setDraft(original ? structuredClone(original) : null), [original]);

  if (query.isError) return <div className="page"><ErrorState message={query.error.message} onRetry={() => query.refetch()} /></div>;
  if (!query.data || !draft) return <div className="page"><div className="skeleton-row" /></div>;

  const schema = query.data.schema;
  const dirty = JSON.stringify(draft) !== JSON.stringify(original);
  const all: Record<string, FieldSchema> = { ...schema.fields, ...schema.systemFields };
  const withNested: Record<string, FieldSchema> = { ...all, ...schema.filterFields };
  const fieldTitle = (name: string) => (withNested[name] ? fieldLabel(withNested[name]) : name);

  const onSave = async () => {
    const { config } = await save.mutateAsync(draft);
    const { isDefault: _ignored, ...rest } = config;
    setDraft(rest);
    setSaved(true);
    window.setTimeout(() => setSaved(false), 2500);
  };

  return (
    <div className="page settings">
      <div className="page-head">
        <div>
          <div className="crumbs">
            <Link to="/settings">{t('settings.title')}</Link> / {schema.class.title}
          </div>
          <h1>{t('settings.classTitle', { name: schema.class.title })}</h1>
          {query.data.config.isDefault && <p className="muted">{t('settings.isDefault')}</p>}
        </div>
        <div className="head-actions">
          <Link className="btn" to={`/classes/${schema.class.name}`}>
            {t('settings.openList')}
          </Link>
          <button type="button" className="btn" onClick={() => setConfirmReset(true)} disabled={query.data.config.isDefault}>
            {t('settings.reset')}
          </button>
          <button type="button" className="btn" disabled={!dirty} onClick={() => setDraft(structuredClone(original))}>
            {t('settings.discard')}
          </button>
          <button type="button" className="btn btn-primary" disabled={!dirty || save.isPending} onClick={onSave}>
            {save.isPending ? t('settings.saving') : t('common.save')}
          </button>
        </div>
      </div>
      {save.isError && <div className="form-error">{save.error.message}</div>}
      {saved && <div className="notice" role="status">{t('settings.saved')}</div>}

      <div className="tabs" role="tablist">
        {(['grid', 'filters', 'search', 'detail', 'completeness'] as Tab[]).map((id) => (
          <button key={id} role="tab" aria-selected={tab === id} className={tab === id ? 'is-on' : undefined} onClick={() => setTab(id)}>
            {t(`settings.tab.${id}`)}
          </button>
        ))}
      </div>

      {tab === 'grid' && <GridTab schema={schema} all={all} draft={draft} setDraft={setDraft} fieldTitle={fieldTitle} />}
      {tab === 'filters' && <FiltersTab all={withNested} draft={draft} setDraft={setDraft} fieldTitle={fieldTitle} />}
      {tab === 'search' && <SearchTab all={all} draft={draft} setDraft={setDraft} />}
      {tab === 'detail' && <DetailTab schema={schema} draft={draft} setDraft={setDraft} />}
      {tab === 'completeness' && <CompletenessTab schema={schema} />}

      <Dialog.Root open={confirmReset} onOpenChange={setConfirmReset}>
        <Dialog.Portal>
          <Dialog.Overlay className="overlay" />
          <Dialog.Content className="dialog dialog-sm">
            <Dialog.Title className="dialog-title">{t('settings.reset')}</Dialog.Title>
            <Dialog.Description className="muted">{t('settings.resetText')}</Dialog.Description>
            <div className="dialog-actions">
              <Dialog.Close className="btn">{t('common.cancel')}</Dialog.Close>
              <button
                type="button"
                className="btn btn-danger"
                onClick={async () => {
                  await reset.mutateAsync();
                  setConfirmReset(false);
                }}
              >
                {t('settings.reset')}
              </button>
            </div>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
    </div>
  );
}

interface TabProps {
  all: Record<string, FieldSchema>;
  draft: Draft;
  setDraft: (d: Draft) => void;
  fieldTitle: (name: string) => string;
}

function GridTab({ schema, all, draft, setDraft, fieldTitle }: TabProps & { schema: ClassSchema }) {
  const { t } = useI18n();
  const [newGroup, setNewGroup] = useState('');
  const grid = draft.grid;
  const setGrid = (patch: Partial<Draft['grid']>) => setDraft({ ...draft, grid: { ...grid, ...patch } });
  const setColumn = (i: number, patch: Partial<GridColumnConfig>) =>
    setGrid({ columns: grid.columns.map((c, j) => (j === i ? clean({ ...c, ...patch }) : c)) });
  const gridFields = Object.values(all).filter((f) => f.capabilities.grid && !f.invisible);
  const available = gridFields.filter((f) => !grid.columns.some((c) => c.field === f.name));
  const sortable = gridFields.filter((f) => f.capabilities.sortable);

  return (
    <div className="stack-lg">
      <section className="card-block">
        <h2>{t('settings.general')}</h2>
        <div className="form-grid">
          <label className="field">
            <span>{t('settings.titleField')}</span>
            <select className="input" value={grid.titleField ?? ''} onChange={(e) => setGrid({ titleField: e.target.value || null })}>
              <option value="">—</option>
              {gridFields.map((f) => <option key={f.name} value={f.name}>{f.title}</option>)}
            </select>
          </label>
          <label className="field">
            <span>{t('settings.identifierField')}</span>
            <select className="input" value={grid.identifierField ?? ''} onChange={(e) => setGrid({ identifierField: e.target.value || null })}>
              <option value="">—</option>
              {gridFields.map((f) => <option key={f.name} value={f.name}>{f.title}</option>)}
            </select>
          </label>
          <label className="field">
            <span>{t('settings.defaultSort')}</span>
            <span className="inline">
              <select
                className="input"
                value={grid.defaultSort?.field ?? '@modificationDate'}
                onChange={(e) => setGrid({ defaultSort: { field: e.target.value, direction: grid.defaultSort?.direction ?? 'asc' } })}
              >
                {sortable.map((f) => <option key={f.name} value={f.name}>{f.title}</option>)}
              </select>
              <select
                className="input"
                aria-label={t('settings.direction')}
                value={grid.defaultSort?.direction ?? 'asc'}
                onChange={(e) => setGrid({ defaultSort: { field: grid.defaultSort?.field ?? '@modificationDate', direction: e.target.value as 'asc' | 'desc' } })}
              >
                <option value="asc">{t('settings.asc')}</option>
                <option value="desc">{t('settings.desc')}</option>
              </select>
            </span>
          </label>
          <label className="field">
            <span>{t('settings.pageSize')}</span>
            <input className="input" type="number" min={10} max={500} value={grid.pageSize} onChange={(e) => setGrid({ pageSize: Number(e.target.value) })} />
          </label>
        </div>
      </section>

      <section className="card-block">
        <h2>{t('settings.groups')}</h2>
        <p className="muted">{t('settings.groupsHint')}</p>
        <table className="cfg-table">
          <tbody>
            {grid.groups.map((g, i) => (
              <tr key={g.id}>
                <td>
                  <input
                    className="input"
                    aria-label={t('settings.groupLabel')}
                    value={g.label}
                    onChange={(e) => setGrid({ groups: grid.groups.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)) })}
                  />
                </td>
                <td className="muted mono">{g.id}</td>
                <td className="muted">{t('settings.columnCount', { count: grid.columns.filter((c) => c.group === g.id).length })}</td>
                <td>
                  <MoveButtons
                    name={g.label}
                    index={i}
                    length={grid.groups.length}
                    onMove={(d) => setGrid({ groups: move(grid.groups, i, d) })}
                    onRemove={() => {
                      if (grid.groups.length === 1) return;
                      const groups = grid.groups.filter((_, j) => j !== i);
                      setGrid({ groups, columns: grid.columns.map((c) => (c.group === g.id ? { ...c, group: groups[0].id } : c)) });
                    }}
                  />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <form
          className="inline"
          onSubmit={(e) => {
            e.preventDefault();
            if (!newGroup.trim()) return;
            setGrid({ groups: [...grid.groups, { id: slug(newGroup, grid.groups.map((g) => g.id)), label: newGroup.trim() }] });
            setNewGroup('');
          }}
        >
          <input className="input" placeholder={t('settings.newGroup')} value={newGroup} onChange={(e) => setNewGroup(e.target.value)} />
          <button className="btn" type="submit" disabled={!newGroup.trim()}>{t('settings.addGroup')}</button>
        </form>
      </section>

      <section className="card-block">
        <h2>{t('settings.columns')}</h2>
        <div className="table-scroll">
          <table className="cfg-table">
            <thead>
              <tr>
                <th>{t('settings.field')}</th>
                <th>{t('settings.group')}</th>
                <th>{t('settings.label')}</th>
                <th>{t('settings.width')}</th>
                <th>{t('settings.renderer')}</th>
                <th>{t('settings.subLine')}</th>
                <th>{t('settings.sortable')}</th>
                <th>{t('settings.pinned')}</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {grid.columns.map((c, i) => {
                const f = all[c.field];
                return (
                  <tr key={c.field}>
                    <td>
                      <strong>{fieldTitle(c.field)}</strong>
                      <div className="muted small">{f?.type}{f?.localized ? ` · ${t('columns.localized')}` : ''}</div>
                    </td>
                    <td>
                      <select className="input" aria-label={`${fieldTitle(c.field)}: ${t('settings.group')}`} value={c.group} onChange={(e) => setColumn(i, { group: e.target.value })}>
                        {grid.groups.map((g) => <option key={g.id} value={g.id}>{g.label}</option>)}
                      </select>
                    </td>
                    <td>
                      <input className="input" aria-label={`${fieldTitle(c.field)}: ${t('settings.label')}`} placeholder={f?.title} value={c.label ?? ''} onChange={(e) => setColumn(i, { label: e.target.value || undefined })} />
                    </td>
                    <td>
                      <input
                        className="input input-num"
                        aria-label={`${fieldTitle(c.field)}: ${t('settings.width')}`}
                        type="number"
                        min={40}
                        max={800}
                        placeholder={t('settings.auto')}
                        value={c.width ?? ''}
                        onChange={(e) => setColumn(i, { width: e.target.value ? Number(e.target.value) : undefined })}
                      />
                    </td>
                    <td>
                      <select className="input" aria-label={`${fieldTitle(c.field)}: ${t('settings.renderer')}`} value={c.renderer ?? ''} onChange={(e) => setColumn(i, { renderer: e.target.value || undefined })}>
                        <option value="">{t('settings.rendererDefault')}</option>
                        {RENDERERS.map((r) => <option key={r} value={r}>{t(`settings.renderer.${r}` as never)}</option>)}
                      </select>
                    </td>
                    <td>
                      <select className="input" aria-label={`${fieldTitle(c.field)}: ${t('settings.subLine')}`} value={c.sub ?? ''} onChange={(e) => setColumn(i, { sub: e.target.value || undefined })}>
                        <option value="">—</option>
                        {gridFields.filter((g) => g.name !== c.field).map((g) => <option key={g.name} value={g.name}>{g.title}</option>)}
                      </select>
                    </td>
                    <td>
                      <input
                        type="checkbox"
                        aria-label={`${fieldTitle(c.field)}: ${t('settings.sortable')}`}
                        disabled={!f?.capabilities.sortable}
                        checked={!!f?.capabilities.sortable && c.sortable !== false}
                        onChange={(e) => setColumn(i, { sortable: e.target.checked ? undefined : false })}
                      />
                    </td>
                    <td>
                      <select className="input" aria-label={`${fieldTitle(c.field)}: ${t('settings.pinned')}`} value={c.pinned ?? ''} onChange={(e) => setColumn(i, { pinned: (e.target.value || undefined) as GridColumnConfig['pinned'] })}>
                        <option value="">—</option>
                        <option value="left">{t('settings.left')}</option>
                        <option value="right">{t('settings.right')}</option>
                      </select>
                    </td>
                    <td>
                      <MoveButtons
                        name={fieldTitle(c.field)}
                        index={i}
                        length={grid.columns.length}
                        onMove={(d) => setGrid({ columns: move(grid.columns, i, d) })}
                        onRemove={() => setGrid({ columns: grid.columns.filter((_, j) => j !== i) })}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        <AddSelect
          label={t('settings.addColumn')}
          options={available.map((f) => ({ value: f.name, label: fieldLabel(f) + (f.system ? ` (${t('settings.system')})` : '') }))}
          onAdd={(field) => setGrid({ columns: [...grid.columns, { field, group: grid.groups[grid.groups.length - 1].id }] })}
        />
        <p className="muted small">{t('settings.unsupportedHint', { count: Object.values(schema.fields).filter((f) => !f.supported).length })}</p>
      </section>
    </div>
  );
}

function FiltersTab({ all, draft, setDraft, fieldTitle }: TabProps) {
  const { t } = useI18n();
  const filters = draft.filters;
  const setFilters = (next: FilterConfig[]) => setDraft({ ...draft, filters: next });
  const setFilter = (i: number, patch: Partial<FilterConfig>) => setFilters(filters.map((f, j) => (j === i ? clean({ ...f, ...patch }) : f)));
  const available = Object.values(all).filter((f) => f.capabilities.filterable && f.filterWidgets?.length && !filters.some((x) => x.field === f.name));

  return (
    <section className="card-block">
      <h2>{t('settings.filters')}</h2>
      <p className="muted">{t('settings.filtersHint')}</p>
      <div className="table-scroll">
        <table className="cfg-table">
          <thead>
            <tr>
              <th>{t('settings.field')}</th>
              <th>{t('settings.widget')}</th>
              <th>{t('settings.label')}</th>
              <th>{t('settings.placeholder')}</th>
              <th>{t('settings.position')}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {filters.map((f, i) => {
              const field = all[f.field];
              return (
                <tr key={f.field}>
                  <td>
                    <strong>{fieldTitle(f.field)}</strong>
                    <div className="muted small">{field?.type}</div>
                  </td>
                  <td>
                    <select className="input" aria-label={`${fieldTitle(f.field)}: ${t('settings.widget')}`} value={f.widget} onChange={(e) => setFilter(i, { widget: e.target.value as FilterConfig['widget'] })}>
                      {(field?.filterWidgets ?? []).map((w) => <option key={w} value={w}>{t(`settings.widget.${w}` as never)}</option>)}
                    </select>
                  </td>
                  <td>
                    <input className="input" aria-label={`${fieldTitle(f.field)}: ${t('settings.label')}`} placeholder={field?.title} value={f.label ?? ''} onChange={(e) => setFilter(i, { label: e.target.value || undefined })} />
                  </td>
                  <td>
                    <input
                      className="input"
                      aria-label={`${fieldTitle(f.field)}: ${t('settings.placeholder')}`}
                      disabled={f.widget !== 'text'}
                      value={f.placeholder ?? ''}
                      onChange={(e) => setFilter(i, { placeholder: e.target.value || undefined })}
                    />
                  </td>
                  <td>
                    <select className="input" aria-label={`${fieldTitle(f.field)}: ${t('settings.position')}`} value={f.more ? 'more' : 'bar'} onChange={(e) => setFilter(i, { more: e.target.value === 'more' })}>
                      <option value="bar">{t('settings.inBar')}</option>
                      <option value="more">{t('settings.inMore')}</option>
                    </select>
                  </td>
                  <td>
                    <MoveButtons
                      name={fieldTitle(f.field)}
                      index={i}
                      length={filters.length}
                      onMove={(d) => setFilters(move(filters, i, d))}
                      onRemove={() => setFilters(filters.filter((_, j) => j !== i))}
                    />
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <AddSelect
        label={t('settings.addFilter')}
        options={available.map((f) => ({ value: f.name, label: fieldLabel(f) + (f.system ? ` (${t('settings.system')})` : '') }))}
        onAdd={(field) => setFilters([...filters, { field, widget: all[field].filterWidgets![0], more: true }])}
      />
    </section>
  );
}

/** Section overrides for the detail page; sections themselves come from the class layout. */
function DetailTab({ schema, draft, setDraft }: { schema: ClassSchema; draft: Draft; setDraft: (d: Draft) => void }) {
  const { t } = useI18n();
  const base = useMemo(() => listSections(schema.layout), [schema.layout]);
  const overrides = draft.detail?.sections ?? [];
  const pos = (id: string) => {
    const i = overrides.findIndex((o) => o.id === id);
    return i < 0 ? overrides.length + base.findIndex((b) => b.id === id) : i;
  };
  const rows = [...base].sort((a, b) => pos(a.id) - pos(b.id)).map((b) => ({ ...b, ...overrides.find((o) => o.id === b.id), layoutTitle: b.title }));
  const write = (next: typeof rows) =>
    setDraft({ ...draft, detail: { sections: next.map((r) => clean({ id: r.id, title: r.title !== r.layoutTitle ? r.title || undefined : undefined, hidden: r.hidden || undefined, columns: r.columns === 1 ? 1 : undefined })) } });
  const setRow = (i: number, patch: Partial<(typeof rows)[number]>) => write(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

  return (
    <section className="card-block">
      <h2>{t('detail.sections')}</h2>
      <p className="muted">{t('detail.sectionsHint')}</p>
      <div className="table-scroll">
        <table className="cfg-table">
          <thead>
            <tr>
              <th>{t('detail.sectionTitle')}</th>
              <th>{t('detail.columns')}</th>
              <th>{t('detail.hidden')}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {rows.map((r, i) => (
              <tr key={r.id} className={r.hidden ? 'is-muted' : undefined}>
                <td>
                  <input className="input" aria-label={`${r.layoutTitle ?? r.id}: ${t('detail.sectionTitle')}`} placeholder={r.layoutTitle ?? r.id} value={r.title !== r.layoutTitle ? r.title ?? '' : ''} onChange={(e) => setRow(i, { title: e.target.value || r.layoutTitle })} />
                  <div className="muted small mono">{r.id}</div>
                </td>
                <td>
                  <select className="input" aria-label={`${r.layoutTitle ?? r.id}: ${t('detail.columns')}`} value={r.columns === 1 ? 1 : 2} onChange={(e) => setRow(i, { columns: Number(e.target.value) as 1 | 2 })}>
                    <option value={2}>2</option>
                    <option value={1}>1</option>
                  </select>
                </td>
                <td>
                  <input type="checkbox" aria-label={`${r.layoutTitle ?? r.id}: ${t('detail.hidden')}`} checked={!!r.hidden} onChange={(e) => setRow(i, { hidden: e.target.checked })} />
                </td>
                <td>
                  <span className="inline">
                    <button type="button" className="icon-btn" disabled={i === 0} aria-label="↑" onClick={() => write(move(rows, i, -1))}>↑</button>
                    <button type="button" className="icon-btn" disabled={i === rows.length - 1} aria-label="↓" onClick={() => write(move(rows, i, 1))}>↓</button>
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}

function SearchTab({ all, draft, setDraft }: Omit<TabProps, 'fieldTitle'>) {
  const { t } = useI18n();
  const fields = draft.search.fields;
  const searchable = Object.values(all).filter((f) => f.capabilities.searchable);
  return (
    <section className="card-block">
      <h2>{t('settings.search')}</h2>
      <p className="muted">{t('settings.searchHint')}</p>
      <div className="checklist-items columns-2">
        {searchable.map((f) => (
          <label key={f.name} className="check">
            <input
              type="checkbox"
              checked={fields.includes(f.name)}
              onChange={() =>
                setDraft({ ...draft, search: { ...draft.search, fields: fields.includes(f.name) ? fields.filter((x) => x !== f.name) : [...fields, f.name] } })
              }
            />
            <span>{f.title}</span>
            {f.localized && <span className="tag tag-xs">{t('columns.localized')}</span>}
          </label>
        ))}
      </div>
      <h2>{t('settings.visibility')}</h2>
      <label className="check">
        <input type="checkbox" checked={draft.search.global !== false} onChange={(e) => setDraft({ ...draft, search: { ...draft.search, global: e.target.checked } })} />
        <span>{t('settings.inGlobalSearch')}</span>
      </label>
      <label className="check">
        <input type="checkbox" checked={draft.menu !== false} onChange={(e) => setDraft({ ...draft, menu: e.target.checked })} />
        <span>{t('settings.inMenu')}</span>
      </label>
    </section>
  );
}

function AddSelect({ label, options, onAdd }: { label: string; options: { value: string; label: string }[]; onAdd: (v: string) => void }) {
  if (!options.length) return null;
  return (
    <select className="input add-select" value="" aria-label={label} onChange={(e) => e.target.value && onAdd(e.target.value)}>
      <option value="">+ {label}</option>
      {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
    </select>
  );
}

/** Drop undefined keys so a draft compares equal to what the server returns. */
function clean<T extends object>(obj: T): T {
  return Object.fromEntries(Object.entries(obj).filter(([, v]) => v !== undefined)) as T;
}
