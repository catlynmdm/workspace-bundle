import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';

export type FieldKind = 'text' | 'options' | 'number' | 'bool' | 'date' | 'relation' | 'relationOne' | 'multi' | 'image' | 'gallery';
export type Metric = 'count' | 'sum' | 'avg' | 'min' | 'max';
export type Chart = 'bar' | 'line' | 'table';

export interface ReportCondition {
  field: string;
  op: string;
  value?: string | null;
}

export interface Report {
  id?: string;
  name: string;
  group: string;
  description: string;
  class: string;
  type: 'grouped' | 'list';
  groupBy?: string;
  bucket?: 'month' | 'year' | null;
  metric?: Metric;
  metricField?: string | null;
  chart: Chart;
  sort?: 'value' | 'label';
  columns?: string[];
  sortBy?: string;
  sortDir?: 'asc' | 'desc';
  limit?: number;
  publishedOnly: boolean;
  includeVariants: boolean;
  conditions: ReportCondition[];
  modifiedAt?: number;
}

export type ReportSummary = Pick<Report, 'id' | 'name' | 'group' | 'description' | 'class' | 'type' | 'chart'> & { id: string };

export interface ReportField {
  name: string;
  title: string;
  kind: FieldKind;
  system: boolean;
  localized: boolean;
  group: boolean;
  metric: boolean;
  operators: string[];
  options?: Record<string, string>;
}

export interface ReportClass {
  name: string;
  title: string;
  fields: ReportField[];
}

export interface GroupedRow {
  key: string | null;
  label: string | null;
  value: number | null;
}

export interface GroupedResult {
  type: 'grouped';
  total: number;
  groups: number;
  field: { name: string; title: string; kind: FieldKind };
  metric: { fn: Metric; field: { name: string; title: string } | null };
  rows: GroupedRow[];
}

export interface ListResult {
  type: 'list';
  total: number;
  columns: { name: string; title: string; kind: FieldKind }[];
  rows: { id: number; key: string; cells: Record<string, string | number | boolean | null> }[];
}

export type ReportResult = GroupedResult | ListResult;

export function useReports() {
  return useQuery({
    queryKey: ['reports'],
    queryFn: () => api<{ reports: ReportSummary[]; canManage: boolean }>('/reports'),
  });
}

export function useReportData(id: string | undefined, locale: string) {
  return useQuery({
    queryKey: ['report', id, locale],
    queryFn: () => api<{ report: Report; result: ReportResult }>(`/reports/${id}/data`, { query: { locale } }),
    enabled: !!id,
  });
}

export function useReportFields(enabled: boolean) {
  return useQuery({
    queryKey: ['report-fields'],
    queryFn: () => api<{ classes: ReportClass[] }>('/reports/fields'),
    enabled,
    staleTime: 60_000,
  });
}

export function useSaveReport() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (report: Report) =>
      api<{ report: Report & { id: string } }>(report.id ? `/reports/${report.id}` : '/reports', {
        method: report.id ? 'PUT' : 'POST',
        body: JSON.stringify(report),
      }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['reports'] });
      qc.invalidateQueries({ queryKey: ['report'] });
      qc.invalidateQueries({ queryKey: ['menu'] });
    },
  });
}

export function useDeleteReport() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => api(`/reports/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['reports'] });
      qc.invalidateQueries({ queryKey: ['menu'] });
    },
  });
}

export function previewReport(report: Report, locale: string) {
  return api<{ result: ReportResult }>('/reports/preview', { method: 'POST', body: JSON.stringify(report), query: { locale } });
}
