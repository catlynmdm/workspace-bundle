import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';
import { bootstrap } from '../bootstrap';
import type { Job } from '../api/types';
import type { AssetDetail, AssetFolder, AssetPage, ListParams, MetadataInput, MetaFieldDef, MetaFieldInput, ShareLink, Tag } from './types';

const PAGE = 60;
const json = (body: unknown) => JSON.stringify(body);

export function useFolders(parent: number, enabled = true) {
  return useQuery({
    queryKey: ['dam', 'folders', parent],
    queryFn: () => api<{ folders: AssetFolder[] }>('/asset-library/folders', { query: { parent } }).then((r) => r.folders),
    enabled,
  });
}

export function useAssetPages(p: ListParams) {
  return useInfiniteQuery({
    queryKey: ['dam', 'list', p],
    initialPageParam: 0,
    queryFn: ({ pageParam }) =>
      api<AssetPage>('/asset-library', { query: { folder: p.folder, q: p.q, type: p.type, ext: p.ext, tag: p.tag, usage: p.usage, missing: p.missing, status: p.status, sort: p.sort, desc: p.desc ? 1 : undefined, offset: pageParam, limit: PAGE } }),
    getNextPageParam: (last, all) => {
      const loaded = all.reduce((n, x) => n + x.assets.length, 0);
      return loaded < last.total ? loaded : undefined;
    },
  });
}

export function useAssetDetail(id: number | null) {
  return useQuery({
    queryKey: ['dam', 'asset', id],
    queryFn: () => api<{ asset: AssetDetail }>(`/asset-library/${id}`).then((r) => r.asset),
    enabled: id !== null,
  });
}

export const downloadUrl = (id: number, inline = false) => `${bootstrap.apiBase}/asset-library/${id}/download${inline ? '?inline=1' : ''}`;

/** Everything that shows assets reloads after a change. */
function useChanged() {
  const qc = useQueryClient();
  return () => {
    qc.invalidateQueries({ queryKey: ['dam'] });
    qc.invalidateQueries({ queryKey: ['menu'] });
  };
}

export function useUploadsDone() {
  return useChanged();
}

export function useUpdateAsset(id: number) {
  const changed = useChanged();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (input: { filename?: string; parentId?: number; metadata?: MetadataInput; tags?: number[] }) =>
      api<{ asset: AssetDetail }>(`/asset-library/${id}`, { method: 'PATCH', body: json(input) }).then((r) => r.asset),
    onSuccess: (asset) => {
      qc.setQueryData(['dam', 'asset', id], asset);
      changed();
    },
  });
}

export function useReplaceFile(id: number) {
  const changed = useChanged();
  return useMutation({
    mutationFn: (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return api<{ asset: AssetDetail }>(`/asset-library/${id}/file`, { method: 'POST', body }).then((r) => r.asset);
    },
    onSuccess: changed,
  });
}

export function useDeleteAsset() {
  const changed = useChanged();
  return useMutation({
    mutationFn: ({ id, force }: { id: number; force?: boolean }) => api<{ deleted: boolean }>(`/asset-library/${id}`, { method: 'DELETE', body: json({ force }) }),
    onSuccess: changed,
  });
}

export function useBulk() {
  const changed = useChanged();
  return useMutation({
    mutationFn: (input: { action: 'move' | 'delete' | 'tag' | 'metadata'; ids: number[]; folderId?: number; force?: boolean; tagIds?: number[]; metadata?: MetadataInput }) =>
      api<{ done: number; failed: { id: number; reason: string }[] }>('/asset-library/bulk', { method: 'POST', body: json(input) }),
    onSuccess: changed,
  });
}

export function useFolderActions() {
  const changed = useChanged();
  const create = useMutation({
    mutationFn: (input: { parentId: number; name: string }) =>
      api<{ folder: AssetFolder }>('/asset-library/folders', { method: 'POST', body: json(input) }).then((r) => r.folder),
    onSuccess: changed,
  });
  const update = useMutation({
    mutationFn: ({ id, ...input }: { id: number; name?: string; parentId?: number }) =>
      api<{ folder: AssetFolder }>(`/asset-library/folders/${id}`, { method: 'PATCH', body: json(input) }).then((r) => r.folder),
    onSuccess: changed,
  });
  const remove = useMutation({
    mutationFn: ({ id, confirm }: { id: number; confirm: string }) =>
      api<{ deleted: boolean }>(`/asset-library/folders/${id}`, { method: 'DELETE', body: json({ confirm }) }),
    onSuccess: changed,
  });
  return { create, update, remove };
}

export function useTags(enabled = true) {
  return useQuery({
    queryKey: ['dam', 'tags'],
    queryFn: () => api<{ tags: Tag[]; canAssign: boolean; canCreate: boolean }>('/asset-library/tags'),
    enabled,
    staleTime: 60_000,
  });
}

export function useCreateTag() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (name: string) => api<{ tag: Tag }>('/asset-library/tags', { method: 'POST', body: json({ name }) }).then((r) => r.tag),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['dam', 'tags'] }),
  });
}

export function useRestoreVersion(id: number) {
  const changed = useChanged();
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (versionId: number) =>
      api<{ asset: AssetDetail }>(`/asset-library/${id}/versions/${versionId}/restore`, { method: 'POST' }).then((r) => r.asset),
    onSuccess: (asset) => {
      qc.setQueryData(['dam', 'asset', id], asset);
      changed();
    },
  });
}

/** The ZIP is packed as a job; it shows up in the jobs menu, which offers the file when it is ready. */
export function useZip() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ids: number[]) => api<{ job: Job }>('/asset-library/zip', { method: 'POST', body: json({ ids }) }).then((r) => r.job),
    onSuccess: (job) => qc.setQueryData<Job[]>(['jobs'], (jobs) => [job, ...(jobs ?? []).filter((j) => j.id !== job.id)]),
  });
}

export function useShareLinks(id: number) {
  return useQuery({
    queryKey: ['dam', 'shares', id],
    queryFn: () => api<{ links: ShareLink[]; expiry: (number | null)[] }>(`/asset-library/${id}/shares`),
  });
}

export function useShareActions(id: number) {
  const qc = useQueryClient();
  const refresh = () => qc.invalidateQueries({ queryKey: ['dam', 'shares', id] });
  const create = useMutation({
    mutationFn: (days: number | null) => api<{ link: ShareLink }>(`/asset-library/${id}/shares`, { method: 'POST', body: json({ days }) }).then((r) => r.link),
    onSuccess: refresh,
  });
  const revoke = useMutation({
    mutationFn: (shareId: number) => api(`/asset-library/${id}/shares/${shareId}`, { method: 'DELETE', body: json({}) }),
    onSuccess: refresh,
  });
  return { create, revoke };
}

export function useMetadataFields() {
  return useQuery({
    queryKey: ['dam', 'fields'],
    queryFn: () => api<{ fields: MetaFieldDef[]; types: string[]; assetTypes: string[]; canEdit: boolean }>('/asset-library/fields'),
  });
}

export function useFieldActions() {
  const qc = useQueryClient();
  // asset details and facets show the fields too
  const refresh = () => qc.invalidateQueries({ queryKey: ['dam'] });
  const save = useMutation({
    mutationFn: ({ id, input }: { id: string | null; input: MetaFieldInput }) =>
      api<{ field: MetaFieldDef }>(id ? `/asset-library/fields/${id}` : '/asset-library/fields', { method: id ? 'PUT' : 'POST', body: json(input) }).then((r) => r.field),
    onSuccess: refresh,
  });
  const remove = useMutation({
    mutationFn: (id: string) => api(`/asset-library/fields/${id}`, { method: 'DELETE', body: json({}) }),
    onSuccess: refresh,
  });
  return { save, remove };
}
