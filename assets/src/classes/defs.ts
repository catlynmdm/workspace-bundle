import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';
import type { DefNode, EditNode } from './types';

/** Field collections and object bricks: definitions with fields, edited like a class. */
export type DefKind = 'fieldcollections' | 'objectbricks';

/** The context a kind's fields are checked against, as the type catalogue names it. */
export const CONTEXT: Record<DefKind, string> = { fieldcollections: 'fieldcollection', objectbricks: 'objectbrick' };

export interface Usage {
  class: string;
  field: string;
}

export interface DefSummary {
  key: string;
  title: string;
  group: string;
  fields: number;
  writable: boolean;
  usage: Usage[];
}

export interface BrickTarget {
  classname: string;
  fieldname: string;
}

export interface DefDocument {
  key: string;
  title: string;
  group: string;
  parentClass: string;
  implementsInterfaces: string;
  layoutDefinitions: DefNode;
  classDefinitions?: BrickTarget[];
}

export interface DefLoaded {
  document: DefDocument;
  writable: boolean;
  usage: Usage[];
}

const base = (kind: DefKind) => `/class-editor/${kind}`;
const one = (kind: DefKind, key: string) => `${base(kind)}/${encodeURIComponent(key)}`;

export function useDefinitions(kind: DefKind) {
  return useQuery({
    queryKey: ['class-editor', kind],
    queryFn: () => api<{ definitions: DefSummary[]; targets?: { classname: string; fields: string[] }[] }>(base(kind)),
  });
}

export function useDefinition(kind: DefKind, key: string) {
  return useQuery({
    queryKey: ['class-editor', kind, key],
    queryFn: () => api<{ definition: DefLoaded }>(one(kind, key)).then((r) => r.definition),
  });
}

export const defExportUrl = (apiBase: string, kind: DefKind, key: string) => `${apiBase}${one(kind, key)}/export`;

export function useCreateDefinition(kind: DefKind) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (input: { key: string; title: string; group: string; document?: unknown }) =>
      api<{ definition: DefLoaded }>(base(kind), { method: 'POST', body: JSON.stringify(input) }).then((r) => r.definition),
    onSuccess: () => client.invalidateQueries({ queryKey: ['class-editor', kind] }),
  });
}

export function useSaveDefinition(kind: DefKind, key: string) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (input: { document: DefDocument; confirm: string[] }) =>
      api<{ removed: string[]; definition: DefLoaded }>(one(kind, key), { method: 'PUT', body: JSON.stringify(input) }),
    onSuccess: (r) => {
      client.setQueryData(['class-editor', kind, key], r.definition);
      client.invalidateQueries({ queryKey: ['class-editor', kind], exact: true });
      // objects that hold the definition render its fields
      client.invalidateQueries({ queryKey: ['schema'] });
    },
  });
}

export function useDeleteDefinition(kind: DefKind) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (input: { key: string; confirm: string }) => api(one(kind, input.key), { method: 'DELETE', body: JSON.stringify({ confirm: input.confirm }) }),
    onSuccess: () => client.invalidateQueries({ queryKey: ['class-editor', kind] }),
  });
}

/** Names of the data fields that hold values; block children live inside the block. */
export function fieldNames(root: DefNode | EditNode): string[] {
  const out: string[] = [];
  const walk = (n: DefNode) => {
    if (n.datatype === 'data' && n.fieldtype !== 'localizedfields' && n.name) out.push(String(n.name));
    if (n.fieldtype === 'block') return;
    (n.children ?? []).forEach(walk);
  };
  walk(root);
  return out;
}

/** Saved fields a draft no longer has, so their values would be lost. */
export function removedFields(saved: DefNode, draft: DefNode | EditNode): string[] {
  const now = new Set(fieldNames(draft));
  return fieldNames(saved).filter((n) => !now.has(n));
}
