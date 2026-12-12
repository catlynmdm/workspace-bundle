import { useWidgetData } from '../api/hooks';
import type { DashboardWidget } from '../api/types';

export interface Readiness {
  total: number;
  /** null when no channel has rules */
  percent: number | null;
  /** objects complete in every channel and language */
  ready: number | null;
  channels: {
    code: string;
    name: string;
    percent: number | null;
    ready: number | null;
    locales: { locale: string; percent: number | null; ready: number }[];
  }[];
}

/** Readiness of a class over all channels and languages; the same data as the Channels widget. */
export function useReadiness(className: string | undefined) {
  const scope: DashboardWidget = { id: 'readiness', type: 'channels', title: null, class: className ?? null, range: 'all', from: null, to: null, size: 1, options: {} };
  return useWidgetData<Readiness>(scope, 'en', null);
}

/** Cell colour band: same thresholds as the completeness ring. */
export function band(percent: number): 'low' | 'mid' | 'high' | 'full' {
  return percent >= 100 ? 'full' : percent >= 80 ? 'high' : percent >= 50 ? 'mid' : 'low';
}
