import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';
import type { ClassSchema } from '../api/types';
import type { Backup, ClassDiff, ClassDocument, ClassSummary, CustomLayoutDoc, CustomLayoutSummary, DefNode, TypeInfo } from './types';

const json = (body: unknown) => JSON.stringify(body);

export interface EditorClass {
  document: ClassDocument;
  writable: boolean;
}

export interface Choice { id: string; label: string }
export interface EditorTypes {
  types: TypeInfo[];
  classes: { id: string; name: string }[];
  encryption?: boolean;
  choices?: { units: Choice[]; fieldcollections: Choice[]; objectbricks: Choice[]; selectOptions: Choice[] };
}

export function useEditorTypes() {
  return useQuery({
    queryKey: ['class-editor', 'types'],
    queryFn: () => api<EditorTypes>('/class-editor/types'),
    staleTime: 300_000,
  });
}

export function useEditorClasses() {
  return useQuery({
    queryKey: ['class-editor', 'classes'],
    queryFn: () => api<{ classes: ClassSummary[] }>('/class-editor/classes').then((r) => r.classes),
  });
}

export function useEditorClass(id: string) {
  return useQuery({
    queryKey: ['class-editor', 'class', id],
    queryFn: () => api<{ class: EditorClass }>(`/class-editor/classes/${encodeURIComponent(id)}`).then((r) => r.class),
  });
}

export function useBackups(id: string) {
  return useQuery({
    queryKey: ['class-editor', 'backups', id],
    queryFn: () => api<{ backups: Backup[] }>(`/class-editor/classes/${encodeURIComponent(id)}/backups`).then((r) => r.backups),
  });
}

export const fetchBackup = (id: string, backup: number) =>
  api<{ document: ClassDocument }>(`/class-editor/classes/${encodeURIComponent(id)}/backups/${backup}`).then((r) => r.document);

export const planClass = (id: string, document: ClassDocument, renames: Record<string, string>) =>
  api<{ diff: ClassDiff }>(`/class-editor/classes/${encodeURIComponent(id)}/plan`, { method: 'POST', body: json({ document, renames }) }).then((r) => r.diff);

export const previewClass = (id: string, document: ClassDocument) =>
  api<{ schema: ClassSchema }>(`/class-editor/classes/${encodeURIComponent(id)}/preview`, { method: 'POST', body: json({ document }) }).then((r) => r.schema);

export const exportUrl = (apiBase: string, id: string) => `${apiBase}/class-editor/classes/${encodeURIComponent(id)}/export`;

export function useCreateClass() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (input: { name: string; title: string; id?: string; document?: unknown }) =>
      api<{ class: EditorClass }>('/class-editor/classes', { method: 'POST', body: json(input) }).then((r) => r.class),
    onSuccess: () => client.invalidateQueries({ queryKey: ['class-editor'] }),
  });
}

export interface DeletedClass {
  id: number;
  classId: string;
  name: string;
  date: string;
  user: string | null;
}

export function useDeletedClasses() {
  return useQuery({
    queryKey: ['class-editor', 'deleted'],
    queryFn: () => api<{ classes: DeletedClass[] }>('/class-editor/deleted').then((r) => r.classes),
  });
}

export function useRestoreDeleted() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ backup, name }: { backup: number; name?: string }) =>
      api<{ class: EditorClass }>(`/class-editor/deleted/${backup}/restore`, { method: 'POST', body: json(name ? { name } : {}) }).then((r) => r.class),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: ['class-editor'] });
      client.invalidateQueries({ queryKey: ['menu'] });
    },
  });
}

/** Reads a classic export file; null when it is not one. The name comes from class_<Name>_export.json. */
export async function readExportFile(file: File): Promise<{ document: Record<string, unknown>; name: string } | null> {
  try {
    const data = JSON.parse(await file.text()) as Record<string, unknown>;
    if (!data || typeof data !== 'object' || !data.layoutDefinitions) return null;
    const m = /^(?:class|fieldcollection|objectbrick)_(.+?)_export\.json$/i.exec(file.name);
    return { document: data, name: m?.[1] ?? '' };
  } catch {
    return null;
  }
}

export function useSaveClass(id: string) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (input: { document: ClassDocument; renames: Record<string, string>; confirm: string[]; reason: 'save' | 'import' | 'restore' }) =>
      api<{ diff: ClassDiff; class: EditorClass }>(`/class-editor/classes/${encodeURIComponent(id)}`, { method: 'PUT', body: json(input) }),
    onSuccess: (r) => {
      client.setQueryData(['class-editor', 'class', id], r.class);
      // grids, detail pages and the menu read the class schema
      client.invalidateQueries({ queryKey: ['class-editor', 'classes'] });
      client.invalidateQueries({ queryKey: ['class-editor', 'backups', id] });
      client.invalidateQueries({ queryKey: ['schema'] });
      client.invalidateQueries({ queryKey: ['menu'] });
    },
  });
}

export function useDeleteClass() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, confirm }: { id: string; confirm: string }) =>
      api<{ deleted: boolean }>(`/class-editor/classes/${encodeURIComponent(id)}`, { method: 'DELETE', body: json({ confirm }) }),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: ['class-editor'] });
      client.invalidateQueries({ queryKey: ['menu'] });
    },
  });
}

const layoutsUrl = (classId: string, layout?: string) =>
  `/class-editor/classes/${encodeURIComponent(classId)}/layouts${layout ? `/${encodeURIComponent(layout)}` : ''}`;

export function useCustomLayouts(classId: string) {
  return useQuery({
    queryKey: ['class-editor', 'layouts', classId],
    queryFn: () => api<{ layouts: CustomLayoutSummary[] }>(layoutsUrl(classId)).then((r) => r.layouts),
  });
}

export function useCustomLayout(classId: string, layout: string | null) {
  return useQuery({
    queryKey: ['class-editor', 'layout', classId, layout],
    queryFn: () => api<{ layout: CustomLayoutDoc }>(layoutsUrl(classId, layout!)).then((r) => r.layout),
    enabled: !!layout,
  });
}

/** The list with `saved` added or replaced, or with `removed` taken out. */
export function patchLayouts(list: CustomLayoutSummary[] | undefined, saved?: CustomLayoutDoc, removed?: string): CustomLayoutSummary[] | undefined {
  if (!list) return list;
  if (removed) return list.filter((l) => l.id !== removed);
  if (!saved) return list;
  const { layoutDefinitions: _, ...summary } = saved;
  const rest = list.map((l) => (summary.default && l.default ? { ...l, default: false } : l));
  return rest.some((l) => l.id === summary.id) ? rest.map((l) => (l.id === summary.id ? summary : l)) : [...rest, summary];
}

/**
 * Detail pages offer the layouts in their switcher, so they reload too. The list is
 * patched from the response instead of refetched at once: a server that keeps layouts
 * in config files can answer a read straight after the write from the old config.
 */
function useLayoutChanged(classId: string) {
  const client = useQueryClient();
  return (saved?: CustomLayoutDoc, removed?: string) => {
    if (saved) client.setQueryData(['class-editor', 'layout', classId, saved.id], saved);
    client.setQueryData<CustomLayoutSummary[]>(['class-editor', 'layouts', classId], (list) => patchLayouts(list, saved, removed));
    client.invalidateQueries({ queryKey: ['class-editor', 'layouts', classId], refetchType: 'none' });
    client.invalidateQueries({ queryKey: ['object'] });
    client.invalidateQueries({ queryKey: ['object-new'] });
  };
}

export function useCreateLayout(classId: string) {
  const changed = useLayoutChanged(classId);
  return useMutation({
    mutationFn: (input: { name: string; description?: string; from?: string }) =>
      api<{ layout: CustomLayoutDoc }>(layoutsUrl(classId), { method: 'POST', body: json(input) }).then((r) => r.layout),
    onSuccess: (layout) => changed(layout),
  });
}

export function useSaveLayout(classId: string) {
  const changed = useLayoutChanged(classId);
  return useMutation({
    mutationFn: ({ id, ...input }: { id: string; name: string; description: string; default: boolean; modificationDate: number; layoutDefinitions: DefNode }) =>
      api<{ layout: CustomLayoutDoc }>(layoutsUrl(classId, id), { method: 'PUT', body: json(input) }).then((r) => r.layout),
    onSuccess: (layout) => changed(layout),
  });
}

export function useDeleteLayout(classId: string) {
  const changed = useLayoutChanged(classId);
  return useMutation({
    mutationFn: (id: string) => api<{ deleted: boolean }>(layoutsUrl(classId, id), { method: 'DELETE', body: json({}) }),
    onSuccess: (_, id) => changed(undefined, id),
  });
}
