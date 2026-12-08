import { useMemo } from 'react';
import { useSearchParams } from 'react-router';
import type { FilterState, FilterValue, SavedView, ViewState } from './api/types';

/** URL keys holding list state; "locale" is shared with the rest of the app. */
const KEYS = ['page', 'sort', 'q', 'f', 'cols', 'ps', 'view'] as const;

export interface ListState {
  page: number;
  sort: string | null;
  q: string;
  filters: FilterState;
  columns: string[] | null;
  pageSize: number | null;
  /** saved view id, "default" for the plain class layout, null when nothing chosen yet */
  view: string | null;
}

function parseFilters(raw: string | null): FilterState {
  if (!raw) return {};
  try {
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
  } catch {
    return {};
  }
}

export function isActive(value: FilterValue | undefined): boolean {
  if (!value) return false;
  if (value.op === 'empty' || value.op === 'notEmpty' || value.is || value.preset) return true;
  if (value.values?.length) return true;
  return [value.value, value.min, value.max, value.from, value.to].some((v) => v !== undefined && v !== null && v !== '');
}

export function cleanFilters(filters: FilterState): FilterState {
  return Object.fromEntries(Object.entries(filters).filter(([, v]) => isActive(v)));
}

export function toViewState(state: ListState): ViewState {
  const out: ViewState = {};
  if (state.columns) out.columns = state.columns;
  const filters = cleanFilters(state.filters);
  if (Object.keys(filters).length) out.filters = filters;
  if (state.sort) out.sort = state.sort;
  if (state.pageSize) out.pageSize = state.pageSize;
  if (state.q) out.q = state.q;
  return out;
}

/** Order-insensitive comparison of two view states. */
export function sameState(a: ViewState, b: ViewState): boolean {
  const norm = (s: ViewState) =>
    JSON.stringify(s, (_, v) =>
      v && typeof v === 'object' && !Array.isArray(v) ? Object.fromEntries(Object.entries(v).sort(([x], [y]) => x.localeCompare(y))) : v,
    );
  return norm(a) === norm(b);
}

export function useListState() {
  const [params, setParams] = useSearchParams();

  const state = useMemo<ListState>(
    () => ({
      page: Math.max(1, Number(params.get('page')) || 1),
      sort: params.get('sort'),
      q: params.get('q') ?? '',
      filters: parseFilters(params.get('f')),
      columns: params.get('cols') ? params.get('cols')!.split(',').filter(Boolean) : null,
      pageSize: Number(params.get('ps')) || null,
      view: params.get('view'),
    }),
    [params],
  );

  const write = (next: URLSearchParams, patch: Partial<ListState>) => {
    const set = (key: string, value: string | null | undefined) => (value ? next.set(key, value) : next.delete(key));
    if ('page' in patch) set('page', patch.page && patch.page > 1 ? String(patch.page) : null);
    if ('sort' in patch) set('sort', patch.sort);
    if ('q' in patch) set('q', patch.q?.trim());
    if ('filters' in patch) {
      const filters = cleanFilters(patch.filters ?? {});
      set('f', Object.keys(filters).length ? JSON.stringify(filters) : null);
    }
    if ('columns' in patch) set('cols', patch.columns?.length ? patch.columns.join(',') : null);
    if ('pageSize' in patch) set('ps', patch.pageSize ? String(patch.pageSize) : null);
    if ('view' in patch) set('view', patch.view);
  };

  /** Changing anything but the page goes back to page 1. */
  const update = (patch: Partial<ListState>, options: { replace?: boolean } = {}) =>
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        write(next, 'page' in patch ? patch : { ...patch, page: 1 });
        return next;
      },
      { replace: options.replace },
    );

  const setFilter = (field: string, value: FilterValue | undefined) => {
    const filters = { ...state.filters };
    if (value && isActive(value)) filters[field] = value;
    else delete filters[field];
    update({ filters });
  };

  const applyView = (view: SavedView | null, options: { replace?: boolean } = {}) =>
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        KEYS.forEach((k) => next.delete(k));
        const s = view?.state ?? {};
        write(next, {
          sort: s.sort ?? null,
          q: s.q ?? '',
          filters: s.filters ?? {},
          columns: s.columns ?? null,
          pageSize: s.pageSize ?? null,
          view: view ? String(view.id) : 'default',
        });
        return next;
      },
      { replace: options.replace },
    );

  const hasAnyState = KEYS.some((k) => params.has(k));

  return { state, update, setFilter, applyView, hasAnyState };
}
