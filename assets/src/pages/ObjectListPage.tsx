import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { Link, useParams } from 'react-router';
import type { SortingState } from '@tanstack/react-table';
import * as Tooltip from '@radix-ui/react-tooltip';
import { useClassSchema, useListing, useViews } from '../api/hooks';
import type { GridColumnConfig, ListingItem } from '../api/types';
import { api, ApiError } from '../api/client';
import { useQueryClient } from '@tanstack/react-query';
import { bootstrap } from '../bootstrap';
import { DataGrid } from '../grid/DataGrid';
import { ColumnsMenu } from '../grid/ColumnsMenu';
import { FilterBar } from '../filters/FilterBar';
import { SearchBox } from '../filters/SearchBox';
import { ViewsMenu } from '../views/ViewsMenu';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { useChannelParam, useDataLocale } from '../useDataLocale';
import { cleanFilters, toViewState, useListState } from '../listState';
import { EmptyState, ErrorState } from '../components/States';
import { BulkBar } from '../bulk/BulkBar';
import { canBulkEdit, canExport } from '../bulk/permissions';
import { useStartJob } from '../api/hooks';
import type { JobSelection } from '../api/types';

const PAGE_SIZES = [25, 50, 100, 200];
const OTHER_GROUP = '_other';

function parseSort(value: string | null): SortingState {
  if (!value) return [];
  return value.startsWith('-') ? [{ id: value.slice(1), desc: true }] : [{ id: value, desc: false }];
}

export function ObjectListPage() {
  const { className } = useParams();
  const { t, number } = useI18n();
  const [locale] = useDataLocale();
  const [channel] = useChannelParam();
  const schemaQuery = useClassSchema(className);
  const viewsQuery = useViews(className);
  const { state, update, setFilter, applyView, hasAnyState } = useListState();
  const schema = schemaQuery.data?.schema;
  const config = schemaQuery.data?.config;

  // first visit without any list state in the URL: open the user's or the class default view
  const defaultView = viewsQuery.data?.views.find((v) => v.id === viewsQuery.data?.defaultViewId) ?? null;
  useEffect(() => {
    if (!hasAnyState && defaultView) applyView(defaultView, { replace: true });
  }, [className, hasAnyState, defaultView]); // eslint-disable-line react-hooks/exhaustive-deps
  const waitingForView = !hasAnyState && (viewsQuery.isLoading || !!defaultView);

  const fallbackSort = config?.grid.defaultSort
    ? `${config.grid.defaultSort.direction === 'desc' ? '-' : ''}${config.grid.defaultSort.field}`
    : null;
  const sortParam = state.sort ?? fallbackSort;
  const pageSize = state.pageSize ?? config?.grid.pageSize ?? bootstrap.defaultPageSize ?? 50;
  const filters = useMemo(() => cleanFilters(state.filters), [state.filters]);
  const filtered = Object.keys(filters).length > 0 || !!state.q;

  const listing = useListing(
    config ? className : undefined,
    {
      page: state.page,
      pageSize,
      sort: sortParam ?? undefined,
      locale,
      filters,
      q: state.q || undefined,
      channel: channel ?? undefined,
      fields: state.columns ?? undefined,
    },
    !waitingForView,
  );

  const columnFields = state.columns ?? config?.grid.columns.map((c) => c.field) ?? [];
  const gridColumns = useMemo<GridColumnConfig[]>(
    () => columnFields.map((f) => config?.grid.columns.find((c) => c.field === f) ?? { field: f, group: OTHER_GROUP }),
    [columnFields.join(','), config], // eslint-disable-line react-hooks/exhaustive-deps
  );
  const groups = useMemo(() => [...(config?.grid.groups ?? []), { id: OTHER_GROUP, label: t('grid.otherFields') }], [config, t]);

  const rowHrefRef = useRef<(item: ListingItem) => string>(() => '');
  const rowActions = useCallback(
    (item: ListingItem) => (
      <span className="row-actions">
        <Tooltip.Root>
          <Tooltip.Trigger asChild>
            <Link className="icon-btn" to={rowHrefRef.current(item)} aria-label={t('list.editRow', { name: item.key })}>
              <Icon name="edit" size={16} />
            </Link>
          </Tooltip.Trigger>
          <Tooltip.Portal>
            <Tooltip.Content className="tooltip" side="left" sideOffset={4}>
              {t('detail.edit')}
            </Tooltip.Content>
          </Tooltip.Portal>
        </Tooltip.Root>
        <Dropdown.Root>
          <Dropdown.Trigger className="icon-btn" aria-label={t('list.rowMenu', { name: item.key })}>
            <Icon name="more" size={18} strokeWidth={3.5} />
          </Dropdown.Trigger>
          <Dropdown.Portal>
            <Dropdown.Content className="menu" align="end" sideOffset={4}>
              <Dropdown.Item className="menu-item" asChild>
                <Link to={rowHrefRef.current(item)}>{t('list.open')}</Link>
              </Dropdown.Item>
            </Dropdown.Content>
          </Dropdown.Portal>
        </Dropdown.Root>
      </span>
    ),
    [t],
  );

  // selection: picked ids, or "everything matching" once the user asks for it
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [allMatching, setAllMatching] = useState(false);
  const selectionKey = JSON.stringify([className, filters, state.q, locale, channel]);
  useEffect(() => {
    setSelected(new Set());
    setAllMatching(false);
  }, [selectionKey]);
  const onSelectedChange = useCallback((next: Set<number> | ((prev: Set<number>) => Set<number>)) => {
    setSelected(next);
    setAllMatching(false);
  }, []);
  const matching: JobSelection = { all: true, filters, q: state.q || undefined, locale, channel: channel ?? undefined, sort: sortParam ?? undefined };
  const startExport = useStartJob(className ?? '');

  const qc = useQueryClient();
  const saveCell = useCallback(
    async (item: ListingItem, field: string, value: unknown) => {
      await api(`/objects/${item.id}`, {
        method: 'PUT',
        body: JSON.stringify({ values: { [field]: value }, locale, modificationDate: item.modificationDate, note: 'Edited in grid' }),
      });
      await qc.invalidateQueries({ queryKey: ['listing'] });
    },
    [locale, qc],
  );

  const rowHref = useCallback(
    (item: ListingItem) => `/classes/${className}/${item.id}?locale=${locale}${channel ? `&channel=${channel}` : ''}`,
    [className, locale, channel],
  );
  rowHrefRef.current = rowHref;

  if (schemaQuery.isError) {
    const err = schemaQuery.error;
    return (
      <div className="page">
        {err instanceof ApiError && err.status === 404 ? (
          <EmptyState text={t('class.unknown')} />
        ) : (
          <ErrorState message={err.message} onRetry={() => schemaQuery.refetch()} />
        )}
      </div>
    );
  }

  const data = listing.data;
  const total = data?.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / pageSize));
  const from = total ? (state.page - 1) * pageSize + 1 : 0;
  const to = Math.min(total, state.page * pageSize);
  const activeViewId = state.view && state.view !== 'default' ? Number(state.view) : null;
  const searchTitles = (config?.search.fields ?? []).map((f) => schema?.fields[f]?.title ?? schema?.systemFields[f]?.title ?? f);
  const canConfigure = bootstrap.user.admin || bootstrap.user.permissions.catlyn_workspace_configure_classes;
  const clearAll = () => update({ filters: {}, q: '' });

  const title = schema?.class.title ?? className ?? '';
  const searchField = schema && config && (
    <div className="ffield ffield-search">
      <label className="ffield-label" htmlFor="list-search">
        {/* a short list names its fields, as in "SKU / EAN" */}
        {searchTitles.length > 0 && searchTitles.length <= 2 ? searchTitles.join(' / ') : t('search.label')}
      </label>
      <div className="ffield-control">
        <SearchBox
          id="list-search"
          value={state.q}
          onChange={(q) => update({ q })}
          placeholder={searchTitles.length ? t('search.placeholder', { fields: searchTitles.join(', ') }) : t('search.label')}
        />
      </div>
    </div>
  );

  return (
    <Tooltip.Provider delayDuration={300}>
      <div className="page page-list">
        <div className="list-head">
          <div className="list-title">
            <h1>
              {title}
              {config?.isDefault && (
                <span className="tag" title={t('list.defaultConfigHint')}>
                  {t('list.defaultConfig')}
                </span>
              )}
            </h1>
            <p className="list-sub" aria-live="polite">
              {!data
                ? t('list.loading')
                : filtered
                  ? t('list.matching', { count: number(total) })
                  : t('list.total', { count: number(total) })}
            </p>
          </div>
          {schema && config && (
            <div className="list-actions">
              <ViewsMenu
                className={schema.class.name}
                views={viewsQuery.data}
                activeId={activeViewId}
                current={toViewState(state)}
                onApply={(v) => applyView(v)}
              />
              <ColumnsMenu
                schema={schema}
                config={config}
                columns={columnFields}
                custom={state.columns !== null}
                onChange={(columns) => update({ columns }, { replace: false })}
              />
              {canConfigure && (
                <Tooltip.Root>
                  <Tooltip.Trigger asChild>
                    <Link className="btn btn-icon" to={`/settings/classes/${schema.class.name}`} aria-label={t('settings.configure')}>
                      <Icon name="settings" size={16} />
                    </Link>
                  </Tooltip.Trigger>
                  <Tooltip.Portal>
                    <Tooltip.Content className="tooltip" sideOffset={4}>
                      {t('settings.configure')}
                    </Tooltip.Content>
                  </Tooltip.Portal>
                </Tooltip.Root>
              )}
              {canExport() && (
                <Dropdown.Root>
                  <Dropdown.Trigger className="btn" disabled={startExport.isPending}>
                    <Icon name="download" size={16} /> {t('export.title')}
                  </Dropdown.Trigger>
                  <Dropdown.Portal>
                    <Dropdown.Content className="menu" align="end" sideOffset={6}>
                      <div className="menu-head">{t('export.currentView', { count: number(total) })}</div>
                      {(['csv', 'xlsx'] as const).map((f) => (
                        <Dropdown.Item
                          key={f}
                          className="menu-item"
                          onSelect={() => startExport.mutate({ type: 'export', selection: matching, options: { format: f, fields: columnFields } })}
                        >
                          {t(`export.${f}`)}
                        </Dropdown.Item>
                      ))}
                    </Dropdown.Content>
                  </Dropdown.Portal>
                </Dropdown.Root>
              )}
              <Link className="btn btn-primary" to={`/classes/${schema.class.name}/new?locale=${locale}`}>
                <Icon name="plus" size={16} /> {t('list.create', { name: title })}
              </Link>
            </div>
          )}
        </div>

        {startExport.isError && <div className="banner banner-error">{startExport.error.message}</div>}

        <div className="list-card">
          {schema && config && (
            <FilterBar
              schema={schema}
              filters={config.filters}
              value={state.filters}
              onChange={setFilter}
              onClear={clearAll}
              clearable={!!state.q}
              leading={searchField}
              ctx={{ className: schema.class.name, locale }}
            />
          )}

          {schema && (selected.size > 0 || allMatching) && (
            <BulkBar
              schema={schema}
              count={allMatching ? total : selected.size}
              selection={allMatching ? matching : { ids: [...selected] }}
              locale={locale}
              exportFields={columnFields}
              selectAll={
                !allMatching && data && total > data.items.length && data.items.every((i) => selected.has(i.id))
                  ? { total, onSelect: () => setAllMatching(true) }
                  : null
              }
              onClear={() => onSelectedChange(new Set())}
              onStarted={() => onSelectedChange(new Set())}
            />
          )}

          {!schema || !config || (!data && !listing.isError) ? (
            <div className="grid-loading" aria-label={t('list.loading')}>
              {Array.from({ length: 8 }).map((_, i) => (
                <div key={i} className="skeleton-row" />
              ))}
            </div>
          ) : listing.isError ? (
            <ErrorState message={listing.error.message} onRetry={() => listing.refetch()} />
          ) : data && data.items.length === 0 ? (
            <div className="state">
              <span>{filtered ? t('list.noMatch') : t('list.empty')}</span>
              {filtered && (
                <button className="btn" onClick={clearAll}>
                  {t('filter.clearAll')}
                </button>
              )}
            </div>
          ) : (
            <DataGrid
              schema={schema}
              columns={gridColumns}
              groups={groups}
              titleField={config.grid.titleField}
              items={data?.items ?? []}
              sort={parseSort(sortParam)}
              onSortChange={(sort) => {
                const s = sort[0];
                update({ sort: s ? `${s.desc ? '-' : ''}${s.id}` : null });
              }}
              rowActions={rowActions}
              rowHref={rowHref}
              {...(canBulkEdit() || canExport() ? { selected, onSelectedChange } : {})}
              busy={listing.isFetching}
              onCellSave={saveCell}
            />
          )}

          <div className="pager">
            <span className="muted">
              {total ? t('list.count', { from: number(from), to: number(to), total: number(total) }) : ''}
            </span>
            <div className="pager-buttons">
              <label className="pager-size">
                <span className="muted">{t('list.perPage')}</span>
                <select
                  className="input input-sm"
                  value={pageSize}
                  onChange={(e) => update({ pageSize: Number(e.target.value) === config?.grid.pageSize ? null : Number(e.target.value) })}
                >
                  {[...new Set([...PAGE_SIZES, pageSize])].sort((a, b) => a - b).map((n) => (
                    <option key={n} value={n}>
                      {n}
                    </option>
                  ))}
                </select>
              </label>
              <span className="muted">{t('list.page', { page: number(state.page), pages: number(pages) })}</span>
              <button className="btn btn-sm" disabled={state.page <= 1} onClick={() => update({ page: state.page - 1 })}>
                {t('list.prev')}
              </button>
              <button className="btn btn-sm" disabled={state.page >= pages} onClick={() => update({ page: state.page + 1 })}>
                {t('list.next')}
              </button>
            </div>
          </div>
        </div>
      </div>
    </Tooltip.Provider>
  );
}
