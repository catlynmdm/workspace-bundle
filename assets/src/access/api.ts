import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';
import type {
  AccessMeta,
  AuditEntry,
  Effective,
  ElementType,
  RoleDetail,
  RoleInput,
  RoleSummary,
  UserDetail,
  UserInput,
  UserSummary,
} from './types';

export interface UserFilters {
  q?: string;
  role?: number;
  status?: 'all' | 'active' | 'inactive';
  kind?: 'all' | 'admin' | 'user';
}

const json = (body: unknown) => JSON.stringify(body);

export function useAccessMeta() {
  return useQuery({ queryKey: ['access', 'meta'], queryFn: () => api<AccessMeta>('/access/meta'), staleTime: 60_000 });
}

export function useUsers(filters: UserFilters) {
  return useQuery({
    queryKey: ['access', 'users', filters],
    queryFn: () => api<{ users: UserSummary[] }>('/access/users', { query: { ...filters } }).then((r) => r.users),
    placeholderData: (previous) => previous,
  });
}

export function useUser(id: number | null) {
  return useQuery({
    queryKey: ['access', 'user', id],
    queryFn: () => api<{ user: UserDetail }>(`/access/users/${id}`).then((r) => r.user),
    enabled: id !== null,
  });
}

export function useEffective(id: number | null) {
  return useQuery({
    queryKey: ['access', 'effective', id],
    queryFn: () => api<Effective>(`/access/users/${id}/effective`),
    enabled: id !== null,
  });
}

export function useRoles() {
  return useQuery({ queryKey: ['access', 'roles'], queryFn: () => api<{ roles: RoleSummary[] }>('/access/roles').then((r) => r.roles) });
}

export function useRole(id: number | null) {
  return useQuery({
    queryKey: ['access', 'role', id],
    queryFn: () => api<{ role: RoleDetail }>(`/access/roles/${id}`).then((r) => r.role),
    enabled: id !== null,
  });
}

/** One user's or role's history; with id 'all', every entry of that type. */
export function useAudit(type: 'user' | 'role', id: number | 'all' | null) {
  return useQuery({
    queryKey: ['access', 'audit', type, id],
    queryFn: () =>
      api<{ entries: AuditEntry[] }>('/access/audit', { query: { type, limit: id === 'all' ? 100 : 50, ...(id === 'all' ? {} : { id }) } }).then((r) => r.entries),
    enabled: id !== null,
  });
}

export function searchElements(type: ElementType, q: string) {
  return api<{ elements: { id: number; path: string; type: string }[] }>('/access/elements', { query: { type, q } }).then((r) => r.elements);
}

/** Any change can move counts, effective rights and the audit log: refresh all of it. */
function useInvalidate() {
  const client = useQueryClient();
  return () => client.invalidateQueries({ queryKey: ['access'] });
}

export function useSaveUser() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id: number | null; input: UserInput }) =>
      id === null
        ? api<{ user: UserDetail; invited?: boolean }>('/access/users', { method: 'POST', body: json(input) })
        : api<{ user: UserDetail }>(`/access/users/${id}`, { method: 'PUT', body: json(input) }),
    onSuccess: invalidate,
  });
}

export function useDeleteUser() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api(`/access/users/${id}`, { method: 'DELETE' }), onSuccess: invalidate });
}

export function useResetPassword() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, mode }: { id: number; mode: 'email' | 'temporary' }) =>
      api<{ sent?: boolean; password?: string }>(`/access/users/${id}/reset-password`, { method: 'POST', body: json({ mode }) }),
    onSuccess: invalidate,
  });
}

export function useResetTwoFactor() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: (id: number) => api<{ user: UserDetail }>(`/access/users/${id}/reset-2fa`, { method: 'POST' }),
    onSuccess: invalidate,
  });
}

/** Upload a picture (File) or remove it (null). */
export function useUserAvatar() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, file }: { id: number; file: File | null }) => {
      if (!file) return api<{ user: UserDetail }>(`/access/users/${id}/avatar`, { method: 'DELETE' });
      const body = new FormData();
      body.append('file', file);
      return api<{ user: UserDetail }>(`/access/users/${id}/avatar`, { method: 'POST', body });
    },
    onSuccess: invalidate,
  });
}

export function useSaveRole() {
  const invalidate = useInvalidate();
  return useMutation({
    mutationFn: ({ id, input }: { id: number | null; input: RoleInput }) =>
      id === null
        ? api<{ role: RoleDetail }>('/access/roles', { method: 'POST', body: json(input) })
        : api<{ role: RoleDetail }>(`/access/roles/${id}`, { method: 'PUT', body: json(input) }),
    onSuccess: invalidate,
  });
}

export function useDeleteRole() {
  const invalidate = useInvalidate();
  return useMutation({ mutationFn: (id: number) => api(`/access/roles/${id}`, { method: 'DELETE' }), onSuccess: invalidate });
}
