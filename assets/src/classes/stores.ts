import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';
import type { DefNode } from './types';

/** Classification stores: keys with one field definition each, groups of keys, collections of groups. */
export interface StoreSummary {
  id: number;
  name: string;
  description: string;
  keys: number;
  groups: number;
  collections: number;
}

export interface KeyRow {
  id: number;
  name: string;
  title: string;
  description: string;
  type: string;
  enabled: boolean;
  groups: number;
}

export interface KeyDoc {
  id: number;
  storeId: number;
  name: string;
  description: string;
  enabled: boolean;
  definition: DefNode;
  groups: { id: number; name: string }[];
  /** values objects hold for this key */
  values: number;
}

export interface GroupRow {
  id: number;
  name: string;
  description: string;
  keys: number;
}

export interface GroupDoc {
  id: number;
  storeId: number;
  name: string;
  description: string;
  keys: { id: number; name: string; title: string; type: string; mandatory: boolean }[];
}

export interface CollectionRow {
  id: number;
  name: string;
  description: string;
  groups: number;
}

export interface CollectionDoc {
  id: number;
  storeId: number;
  name: string;
  description: string;
  groups: { id: number; name: string }[];
}

const PAGE = 50;
const json = (b: unknown) => JSON.stringify(b);
const root = (store: number) => `/class-editor/stores/${store}`;

export function useStores() {
  return useQuery({ queryKey: ['class-editor', 'stores'], queryFn: () => api<{ stores: StoreSummary[] }>('/class-editor/stores').then((r) => r.stores) });
}

export function useKeys(store: number, q: string, disabled: boolean) {
  return useInfiniteQuery({
    queryKey: ['class-editor', 'stores', store, 'keys', q, disabled],
    initialPageParam: 0,
    queryFn: ({ pageParam }) => {
      const params = new URLSearchParams({ q, offset: String(pageParam), limit: String(PAGE), ...(disabled ? { disabled: '1' } : {}) });
      return api<{ keys: KeyRow[]; total: number }>(`${root(store)}/keys?${params}`);
    },
    getNextPageParam: (last, pages) => {
      const loaded = pages.reduce((n, p) => n + p.keys.length, 0);
      return loaded < last.total ? loaded : undefined;
    },
  });
}

/** Every enabled key of a store, for picking keys into a group. */
export const fetchAllKeys = (store: number) => api<{ keys: KeyRow[]; total: number }>(`${root(store)}/keys?limit=200`).then((r) => r.keys);

export function useKey(store: number, id: number | null) {
  return useQuery({
    queryKey: ['class-editor', 'stores', store, 'key', id],
    enabled: id !== null,
    queryFn: () => api<{ key: KeyDoc }>(`${root(store)}/keys/${id}`).then((r) => r.key),
  });
}

export function useGroups(store: number) {
  return useQuery({ queryKey: ['class-editor', 'stores', store, 'groups'], queryFn: () => api<{ groups: GroupRow[] }>(`${root(store)}/groups`).then((r) => r.groups) });
}

export function useGroup(store: number, id: number | null) {
  return useQuery({
    queryKey: ['class-editor', 'stores', store, 'group', id],
    enabled: id !== null,
    queryFn: () => api<{ group: GroupDoc }>(`${root(store)}/groups/${id}`).then((r) => r.group),
  });
}

export function useCollections(store: number) {
  return useQuery({ queryKey: ['class-editor', 'stores', store, 'collections'], queryFn: () => api<{ collections: CollectionRow[] }>(`${root(store)}/collections`).then((r) => r.collections) });
}

export function useCollection(store: number, id: number | null) {
  return useQuery({
    queryKey: ['class-editor', 'stores', store, 'collection', id],
    enabled: id !== null,
    queryFn: () => api<{ collection: CollectionDoc }>(`${root(store)}/collections/${id}`).then((r) => r.collection),
  });
}

/** One mutation for every store write; it refreshes all store queries afterwards. */
export function useStoreWrite() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'PUT' | 'DELETE'; body?: unknown }) =>
      api<Record<string, unknown>>(`/class-editor/stores${path}`, { method, body: json(body ?? {}) }),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: ['class-editor', 'stores'] });
      client.invalidateQueries({ queryKey: ['schema'] });
    },
  });
}
