import type { Theme } from '../bootstrap';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';

export interface PasswordRules { min_length: number; uppercase: boolean; lowercase: boolean; digit: boolean; symbol: boolean }
export interface SearchRules { assets: boolean; documents: boolean; per_group: number }

export interface WorkspaceSettingValues {
  title: string;
  default_page_size: number;
  session_timeout: number;
  reset_token_ttl: number;
  password_policy: PasswordRules;
  upload_folder: string;
  max_upload_mb: number;
  global_search: SearchRules;
  theme: Theme;
}

export interface SettingsState {
  values: WorkspaceSettingValues;
  defaults: WorkspaceSettingValues;
  changed: (keyof WorkspaceSettingValues)[];
  basePath: string;
}

export interface Account {
  name: string;
  firstname: string;
  lastname: string;
  email: string;
  language: string;
  admin: boolean;
  twoFactor: { enabled: boolean; required: boolean };
}

const json = (body: unknown) => JSON.stringify(body);

export function useWorkspaceSettings(enabled = true) {
  return useQuery({ queryKey: ['settings'], queryFn: () => api<SettingsState>('/settings'), enabled });
}

export function useSaveSettings() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (values: Partial<WorkspaceSettingValues>) => api<SettingsState>('/settings', { method: 'PUT', body: json({ values }) }),
    onSuccess: (state) => qc.setQueryData(['settings'], state),
  });
}

export function useResetSettings() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (keys: string[] | null) => api<SettingsState>('/settings', { method: 'DELETE', body: json(keys ? { keys } : {}) }),
    onSuccess: (state) => qc.setQueryData(['settings'], state),
  });
}

export function useAccount() {
  return useQuery({ queryKey: ['account'], queryFn: () => api<{ account: Account }>('/account').then((r) => r.account) });
}

/** Every account write answers with the account; it replaces the cached one. */
export function useAccountWrite() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ path, method, body }: { path: string; method: 'PUT' | 'POST' | 'DELETE'; body?: unknown }) =>
      api<{ account: Account }>(`/account${path}`, { method, body: json(body ?? {}) }),
    onSuccess: (r) => qc.setQueryData(['account'], r.account),
  });
}

export function useTwoFactorSetup() {
  return useMutation({
    mutationFn: () => api<{ secret: string; uri: string; qr: string }>('/account/2fa/setup', { method: 'POST', body: '{}' }),
  });
}
