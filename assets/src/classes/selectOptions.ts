import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';

/** Where a select field uses a set: a class, field collection, object brick or classification store. */
export interface OptionUsage {
  kind: 'class' | 'fieldcollection' | 'objectbrick' | 'classificationstore';
  class: string;
  field: string;
}

export interface SelectOptionSummary {
  id: string;
  group: string;
  enumName: string;
  options: number;
  usage: OptionUsage[];
  writable: boolean;
}

export interface SelectOption {
  value: string;
  label: string;
  name: string;
}

export interface SelectOptionSet {
  id: string;
  group: string;
  enumName: string;
  useTraits: string;
  implementsInterfaces: string;
  options: SelectOption[];
  usage: OptionUsage[];
  writable: boolean;
}

const base = '/class-editor/selectoptions';
const one = (id: string) => `${base}/${encodeURIComponent(id)}`;
const LIST = ['class-editor', 'selectoptions'];

const summaryOf = (s: SelectOptionSet): SelectOptionSummary => ({ id: s.id, group: s.group, enumName: s.enumName, options: s.options.length, usage: s.usage, writable: s.writable });

/** The list with `saved` added or replaced, or with `removed` taken out, sorted by ID like the server sorts it. */
export function patchSets(list: SelectOptionSummary[], saved?: SelectOptionSet, removed?: string): SelectOptionSummary[] {
  const rest = list.filter((x) => x.id !== (saved?.id ?? removed));
  return (saved ? [...rest, summaryOf(saved)] : rest).sort((a, b) => a.id.localeCompare(b.id, undefined, { sensitivity: 'base' }));
}

/**
 * Select options live in config files on most servers, and a read straight after a write can
 * still see the old config. So the cache is updated from the write's response, not refetched.
 */
function useSetChanged() {
  const client = useQueryClient();
  return (saved?: SelectOptionSet, removed?: string) => {
    if (saved) client.setQueryData([...LIST, saved.id], saved);
    if (removed) client.removeQueries({ queryKey: [...LIST, removed], exact: true });
    client.setQueryData<{ selectOptions: SelectOptionSummary[]; provider: string }>(LIST, (r) => (r ? { ...r, selectOptions: patchSets(r.selectOptions, saved, removed) } : r));
    return client.invalidateQueries({ queryKey: LIST, exact: true, refetchType: 'none' });
  };
}

export function useSelectOptionSets(enabled = true) {
  return useQuery({
    queryKey: LIST,
    queryFn: () => api<{ selectOptions: SelectOptionSummary[]; provider: string }>(base),
    enabled,
  });
}

export function useSelectOptionSet(id: string) {
  return useQuery({
    queryKey: [...LIST, id],
    queryFn: () => api<{ selectOptions: SelectOptionSet }>(one(id)).then((r) => r.selectOptions),
    // a set just created or saved is in the cache already; see useSetChanged
    staleTime: 10_000,
  });
}

export function useCreateSelectOptionSet() {
  const changed = useSetChanged();
  return useMutation({
    mutationFn: (input: { id: string; group: string }) =>
      api<{ selectOptions: SelectOptionSet }>(base, { method: 'POST', body: JSON.stringify(input) }).then((r) => r.selectOptions),
    onSuccess: (r) => changed(r),
  });
}

export function useSaveSelectOptionSet(id: string) {
  const changed = useSetChanged();
  return useMutation({
    mutationFn: (input: Pick<SelectOptionSet, 'group' | 'useTraits' | 'implementsInterfaces' | 'options'>) =>
      api<{ selectOptions: SelectOptionSet }>(one(id), { method: 'PUT', body: JSON.stringify(input) }).then((r) => r.selectOptions),
    onSuccess: (r) => changed(r),
  });
}

export function useDeleteSelectOptionSet() {
  const changed = useSetChanged();
  return useMutation({
    mutationFn: (id: string) => api<{ deleted: string }>(one(id), { method: 'DELETE' }),
    onSuccess: (_, id) => changed(undefined, id),
  });
}

/** Moves the option at `from` one place up (-1) or down (+1). */
export function moveOption<T>(list: T[], from: number, step: -1 | 1): T[] {
  const to = from + step;
  if (to < 0 || to >= list.length) return list;
  const next = [...list];
  [next[from], next[to]] = [next[to], next[from]];
  return next;
}
