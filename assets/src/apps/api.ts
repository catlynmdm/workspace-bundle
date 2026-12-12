import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';

export type AppStatus = 'available' | 'downloaded' | 'registered' | 'installed';

export interface AppInfo {
  id: string;
  name: string;
  vendor: string | null;
  description: string;
  package: string | null;
  bundle: string | null;
  bundleName: string | null;
  icon: string | null;
  color: string | null;
  tags: string[];
  /** services the app connects to, with a logo where one ships */
  worksWith?: { name: string; logo: string | null }[];
  href: string | null;
  path: string | null;
  permission: string | null;
  docs: string | null;
  status: AppStatus;
  /** shown in this demo, not switched on */
  restricted: boolean;
  enabled: boolean;
  version: string | null;
  canInstall: boolean;
  canUninstall: boolean;
}

interface AppList {
  apps: AppInfo[];
  /** installing and uninstalling is for administrators */
  canInstall: boolean;
  /** where "Request a demo" leads */
  contactUrl: string | null;
}

const json = (body: unknown) => JSON.stringify(body);

export function useApps() {
  return useQuery({ queryKey: ['apps'], queryFn: () => api<AppList>('/apps') });
}

/** Every change also changes the sidebar's Apps section. */
function useAppMutation<V>(run: (vars: V) => Promise<{ app: AppInfo }>) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: run,
    onSettled: () => {
      void client.invalidateQueries({ queryKey: ['apps'] });
      void client.invalidateQueries({ queryKey: ['menu'] });
    },
  });
}

export const useSwitchApp = () =>
  useAppMutation(({ id, enabled }: { id: string; enabled: boolean }) =>
    api<{ app: AppInfo }>(`/apps/${id}`, { method: 'PUT', body: json({ enabled }) }));

export const useInstallApp = () =>
  useAppMutation((id: string) => api<{ app: AppInfo }>(`/apps/${id}/install`, { method: 'POST', body: json({}) }));

export const useUninstallApp = () =>
  useAppMutation((id: string) => api<{ app: AppInfo }>(`/apps/${id}/uninstall`, { method: 'POST', body: json({ confirm: id }) }));
