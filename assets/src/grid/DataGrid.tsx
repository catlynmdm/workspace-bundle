import { useMemo, useRef, useState } from 'react';
import { flexRender, metaHelper, rowSortingFeature, tableFeatures, useTable, type ColumnDef, type SortingState } from '@tanstack/react-table';
import { useVirtualizer } from '@tanstack/react-virtual';
import type { ClassSchema, FieldSchema, GridColumnConfig, ListingItem } from '../api/types';
import { isEmpty, resolveFieldUi } from '../fields/registry';
import { Link } from 'react-router';
import { useI18n } from '../i18n';
import { canEditInline, InlineEditor } from './InlineEditor';

interface Props {
  schema: ClassSchema;
  columns: GridColumnConfig[];
  groups: { id: string; label: string }[];
  titleField: string | null;
  items: ListingItem[];
  sort: SortingState;
  onSortChange: (sort: SortingState) => void;
  rowActions?: (item: ListingItem) => React.ReactNode;
  /** Link target of the title cell. */
  rowHref?: (item: ListingItem) => string;
  /** Enables the checkbox column. */
  selected?: Set<number>;
  /** Gets an updater so quick successive clicks don't drop each other. */
  onSelectedChange?: (update: (prev: Set<number>) => Set<number>) => void;
  busy?: boolean;
  /** Enables double-click editing of simple fields; rejects with a message on failure. */
  onCellSave?: (item: ListingItem, field: string, value: unknown) => Promise<void>;
}

interface ColumnMeta {
  width: number;
  align: 'left' | 'right' | 'center';
  sortable: boolean;
  pinned?: 'left' | 'right';
  title?: boolean;
}

// sorting runs on the server; the table only tracks which column is sorted
const features = tableFeatures({ rowSortingFeature, columnMeta: metaHelper<ColumnMeta>() });
type GridColumn = ColumnDef<typeof features, ListingItem>;

const ACTIONS_WIDTH = 84;
const SELECT_WIDTH = 44;

function defaultWidth(field: FieldSchema): number {
  if (field.type.startsWith('system.')) return 140;
  if (['checkbox', 'booleanSelect', 'image'].includes(field.type)) return 110;
  if (['numeric', 'slider', 'date', 'quantityValue'].includes(field.type)) return 130;
  return 180;
}

/** Pinned-left columns first, pinned-right last; the relative order is kept. */
function pinOrder(columns: GridColumnConfig[]): GridColumnConfig[] {
  const rank = (c: GridColumnConfig) => (c.pinned === 'left' ? 0 : c.pinned === 'right' ? 2 : 1);
  return [...columns].sort((a, b) => rank(a) - rank(b));
}

export function DataGrid({ schema, columns: configured, groups, titleField, items, sort, onSortChange, rowActions, rowHref, selected, onSelectedChange, busy, onCellSave }: Props) {
  const i18n = useI18n();
  const scrollRef = useRef<HTMLDivElement>(null);
  // read at render time, so column defs stay stable and checkboxes keep focus when toggled
  const selection = useRef({ selected, onSelectedChange, items });
  selection.current = { selected, onSelectedChange, items };
  const selectable = !!(selected && onSelectedChange);
  // the cell being edited; read through a ref so column defs stay stable
  const [editing, setEditing] = useState<{ row: number; field: string } | null>(null);
  const edit = useRef({ editing, setEditing, onCellSave });
  edit.current = { editing, setEditing, onCellSave };

  const columns = useMemo<GridColumn[]>(() => {
    // consecutive columns of the same group share one band cell
    const bands: { group: string; cols: GridColumn[] }[] = [];

    for (const col of pinOrder(configured)) {
      const field = schema.fields[col.field] ?? schema.systemFields[col.field];
      if (!field || !field.capabilities.grid) continue;
      const ui = resolveFieldUi(field, col.renderer);
      const sub = col.sub ? (schema.fields[col.sub] ?? schema.systemFields[col.sub]) : undefined;
      const subUi = sub ? resolveFieldUi(sub) : null;
      const inline = col.field !== titleField && canEditInline(field);
      const meta: ColumnMeta = {
        width: col.width ?? (typeof field.width === 'number' && field.width > 60 ? field.width : defaultWidth(field)),
        align: ui.align ?? 'left',
        sortable: (col.sortable ?? true) && field.capabilities.sortable,
        pinned: col.pinned,
        title: col.field === titleField,
      };
      const def: GridColumn = {
        id: col.field,
        header: col.label ?? field.title,
        accessorFn: (row) => row.values[col.field],
        enableSorting: meta.sortable,
        meta,
        cell: (ctx) => {
          const row = ctx.row.original;
          const content = ui.cell({ value: ctx.getValue(), field, i18n, row });
          const main =
            meta.title && rowHref ? (
              <Link className="cell-link" to={rowHref(row)}>
                {content}
              </Link>
            ) : (
              content
            );
          const subValue = sub ? row.values[sub.name] : undefined;
          const shown =
            !sub || isEmpty(subValue) ? (
              main
            ) : (
              <span className="cell-stack">
                {main}
                <span className="cell-sub">{subUi!.cell({ value: subValue, field: sub, i18n, row })}</span>
              </span>
            );
          if (!inline) return shown;
          const { editing: current, setEditing: open, onCellSave: save } = edit.current;
          if (!save) return shown;
          if (current?.row === row.id && current.field === col.field) {
            return (
              <InlineEditor
                field={field}
                value={ctx.getValue()}
                label={`${col.label || field.title}, ${row.key}`}
                onSave={(v) => save(row, col.field, v).then(() => open(null))}
                onCancel={() => open(null)}
              />
            );
          }
          return (
            <span className="cell-editable" title={i18n.t('grid.doubleClickEdit')} onDoubleClick={() => open({ row: row.id, field: col.field })}>
              {shown}
            </span>
          );
        },
      };
      const group = col.group ?? '';
      const last = bands[bands.length - 1];
      if (last && last.group === group) last.cols.push(def);
      else bands.push({ group, cols: [def] });
    }

    const labels = new Map(groups.map((g) => [g.id, g.label]));
    const grouped: GridColumn[] = bands.map((b, i) => ({
      id: `group:${i}:${b.group}`,
      header: labels.get(b.group) ?? '',
      columns: b.cols,
    }));

    if (selectable) {
      const update = (fn: (prev: Set<number>) => Set<number>) => selection.current.onSelectedChange?.(fn);
      const pageState = () => {
        const { selected: sel = new Set<number>(), items: rows } = selection.current;
        const ids = rows.map((i) => i.id);
        const all = ids.length > 0 && ids.every((id) => sel.has(id));
        return { ids, all, some: !all && ids.some((id) => sel.has(id)) };
      };
      grouped.unshift({
        id: 'group:select',
        header: '',
        columns: [
          {
            id: '@select',
            header: () => {
              const { ids, all, some } = pageState();
              return (
                <input
                  type="checkbox"
                  aria-label={i18n.t('bulk.selectPage')}
                  checked={all}
                  ref={(el) => {
                    if (el) el.indeterminate = some;
                  }}
                  onClick={(e) => e.stopPropagation()}
                  onChange={() =>
                    update((prev) => {
                      const next = new Set(prev);
                      ids.forEach((id) => (all ? next.delete(id) : next.add(id)));
                      return next;
                    })
                  }
                />
              );
            },
            enableSorting: false,
            meta: { width: SELECT_WIDTH, align: 'center', sortable: false, pinned: 'left' } satisfies ColumnMeta,
            cell: (ctx) => (
              <input
                type="checkbox"
                aria-label={i18n.t('bulk.selectRow', { name: ctx.row.original.key })}
                checked={!!selection.current.selected?.has(ctx.row.original.id)}
                onChange={() =>
                  update((prev) => {
                    const next = new Set(prev);
                    const id = ctx.row.original.id;
                    if (next.has(id)) next.delete(id);
                    else next.add(id);
                    return next;
                  })
                }
              />
            ),
          },
        ],
      });
    }

    if (rowActions) {
      grouped.push({
        id: 'group:actions',
        header: '',
        columns: [
          {
            id: '@actions',
            header: '',
            enableSorting: false,
            meta: { width: ACTIONS_WIDTH, align: 'center', sortable: false, pinned: 'right' } satisfies ColumnMeta,
            cell: (ctx) => rowActions(ctx.row.original),
          },
        ],
      });
    }
    return grouped;
  }, [schema, configured, groups, titleField, i18n, rowActions, rowHref, selectable]);

  const table = useTable({
    features,
    data: items,
    columns,
    state: { sorting: sort },
    manualSorting: true,
    enableMultiSort: false,
    sortDescFirst: false,
    onSortingChange: (updater) => onSortChange(typeof updater === 'function' ? updater(sort) : updater),
    getRowId: (row) => String(row.id),
  });

  const leafColumns = table.getAllLeafColumns();
  const metaOf = (id: string) => table.getColumn(id)!.columnDef.meta as ColumnMeta;
  const template = leafColumns.map((c) => `${(c.columnDef.meta as ColumnMeta).width}px`).join(' ');
  const totalWidth = leafColumns.reduce((sum, c) => sum + (c.columnDef.meta as ColumnMeta).width, 0);

  // sticky offsets for pinned columns
  const offsets = useMemo(() => {
    const out = new Map<string, React.CSSProperties>();
    let left = 0;
    for (const c of leafColumns) {
      const m = c.columnDef.meta as ColumnMeta;
      if (m.pinned !== 'left') break;
      out.set(c.id, { position: 'sticky', left, zIndex: 1 });
      left += m.width;
    }
    let right = 0;
    for (const c of [...leafColumns].reverse()) {
      const m = c.columnDef.meta as ColumnMeta;
      if (m.pinned !== 'right') break;
      out.set(c.id, { position: 'sticky', right, zIndex: 1 });
      right += m.width;
    }
    return out;
  }, [leafColumns]);
  const pinClass = (id: string) => {
    const m = metaOf(id);
    return m.pinned ? ` pinned pinned-${m.pinned}` : '';
  };

  const rows = table.getRowModel().rows;
  const virtualizer = useVirtualizer({
    count: rows.length,
    getScrollElement: () => scrollRef.current,
    // rows grow with wrapped titles and second lines, so each one is measured
    estimateSize: () => 64,
    overscan: 12,
  });

  const [groupRow, headerRow] = table.getHeaderGroups();

  return (
    <div className={`grid-scroll${busy ? ' is-busy' : ''}`} ref={scrollRef} role="grid" aria-rowcount={rows.length} aria-busy={busy}>
      <div className="grid-inner" style={{ width: totalWidth, minWidth: '100%' }}>
        <div className="grid-head">
          <div className="grid-band" style={{ gridTemplateColumns: template }}>
            {groupRow.headers.map((h) => (
              <div
                key={h.id}
                className={`band-cell${h.column.columnDef.header ? '' : ' band-blank'}`}
                style={{ gridColumn: `span ${h.colSpan}` }}
              >
                {flexRender(h.column.columnDef.header, h.getContext())}
              </div>
            ))}
          </div>
          <div className="grid-row grid-header" style={{ gridTemplateColumns: template }} role="row">
            {headerRow.headers.map((h) => {
              const meta = h.column.columnDef.meta as ColumnMeta;
              const dir = h.column.getIsSorted();
              const toggle = meta.sortable ? h.column.getToggleSortingHandler() : undefined;
              return (
                <div
                  key={h.id}
                  role="columnheader"
                  aria-sort={dir === 'asc' ? 'ascending' : dir === 'desc' ? 'descending' : 'none'}
                  tabIndex={meta.sortable ? 0 : undefined}
                  className={`hcell align-${meta.align}${meta.sortable ? ' sortable' : ''}${dir ? ' sorted' : ''}${pinClass(h.column.id)}`}
                  style={offsets.get(h.column.id)}
                  onClick={toggle}
                  onKeyDown={(e) => toggle && (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), toggle(e))}
                >
                  <span className="hcell-label">{flexRender(h.column.columnDef.header, h.getContext())}</span>
                  {meta.sortable && <span className="sort-ind">{dir === 'asc' ? '▲' : dir === 'desc' ? '▼' : '↕'}</span>}
                </div>
              );
            })}
          </div>
        </div>

        <div className="grid-body" style={{ height: virtualizer.getTotalSize() }}>
          {virtualizer.getVirtualItems().map((v) => {
            const row = rows[v.index];
            return (
              <div
                key={row.id}
                ref={virtualizer.measureElement}
                data-index={v.index}
                role="row"
                aria-rowindex={v.index + 1}
                className={`grid-row body-row${selected?.has(row.original.id) ? ' is-selected' : ''}`}
                style={{ gridTemplateColumns: template, transform: `translateY(${v.start}px)` }}
              >
                {row.getAllCells().map((cell) => {
                  const meta = cell.column.columnDef.meta as ColumnMeta;
                  return (
                    <div
                      key={cell.id}
                      role="gridcell"
                      className={`cell align-${meta.align}${meta.title ? ' cell-title' : ''}${pinClass(cell.column.id)}`}
                      style={offsets.get(cell.column.id)}
                    >
                      {flexRender(cell.column.columnDef.cell, cell.getContext())}
                    </div>
                  );
                })}
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}
