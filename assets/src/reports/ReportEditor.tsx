import { Icon } from '../layout/icons';
import { useMemo, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { previewReport, useReportFields, useSaveReport, type Report, type ReportCondition, type ReportField, type ReportResult } from './api';

const OPS_WITHOUT_VALUE = ['empty', 'notEmpty', 'true', 'false'];

export function blankReport(className = ''): Report {
  return {
    name: '',
    group: '',
    description: '',
    class: className,
    type: 'grouped',
    groupBy: '',
    bucket: null,
    metric: 'count',
    metricField: null,
    chart: 'bar',
    sort: 'value',
    columns: [],
    sortBy: '@modificationDate',
    sortDir: 'desc',
    limit: 15,
    publishedOnly: false,
    includeVariants: false,
    conditions: [],
  };
}

interface Props {
  initial: Report;
  locale: string;
  onClose: () => void;
  onSaved: (id: string) => void;
}

export function ReportEditor({ initial, locale, onClose, onSaved }: Props) {
  const { t, number } = useI18n();
  const fieldsQuery = useReportFields(true);
  const save = useSaveReport();
  const [r, setR] = useState<Report>(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [preview, setPreview] = useState<ReportResult | null>(null);
  const [previewing, setPreviewing] = useState(false);

  const classes = fieldsQuery.data?.classes ?? [];
  const cls = classes.find((c) => c.name === r.class);
  const fields = useMemo(() => cls?.fields ?? [], [cls]);
  const byName = (name?: string | null) => fields.find((f) => f.name === name);
  const groupField = byName(r.groupBy);
  const set = (patch: Partial<Report>) => {
    setR((prev) => ({ ...prev, ...patch }));
    setPreview(null);
  };

  const errorsOf = (e: unknown) =>
    e instanceof ApiError && e.status === 422 ? ((e.body as { errors?: Record<string, string> })?.errors ?? {}) : { _: e instanceof Error ? e.message : String(e) };

  const submit = async () => {
    setErrors({});
    try {
      const res = await save.mutateAsync(r);
      onSaved(res.report.id);
    } catch (e) {
      setErrors(errorsOf(e));
    }
  };
  const runPreview = async () => {
    setErrors({});
    setPreviewing(true);
    try {
      setPreview((await previewReport(r, locale)).result);
    } catch (e) {
      setErrors(errorsOf(e));
    } finally {
      setPreviewing(false);
    }
  };

  const setCondition = (i: number, patch: Partial<ReportCondition>) =>
    set({ conditions: r.conditions.map((c, j) => (j === i ? { ...c, ...patch } : c)) });
  const err = (key: string) => errors[key] && <div className="field-error">{errors[key]}</div>;
  const fieldLabel = (f: ReportField) => f.title;

  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-wide rep-editor" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{initial.id ? t('report.edit') : t('report.new')}</Dialog.Title>
          {fieldsQuery.isLoading && <div className="skeleton-row" style={{ height: 200 }} />}
          {fieldsQuery.data && (
            <div className="rep-form">
              <div className="rep-grid">
                <label className="rep-field rep-span-2">
                  <span>{t('report.name')}</span>
                  <input className="input" autoFocus value={r.name} onChange={(e) => set({ name: e.target.value })} aria-invalid={!!errors.name} />
                  {err('name')}
                </label>
                <label className="rep-field">
                  <span>{t('report.group')}</span>
                  <input className="input" value={r.group} placeholder={cls?.title ?? t('report.general')} onChange={(e) => set({ group: e.target.value })} />
                </label>
                <label className="rep-field rep-span-3">
                  <span>{t('report.description')}</span>
                  <input className="input" value={r.description} onChange={(e) => set({ description: e.target.value })} />
                </label>
                <label className="rep-field">
                  <span>{t('report.class')}</span>
                  <select className="input" value={r.class} onChange={(e) => set({ class: e.target.value, groupBy: '', metricField: null, columns: [], conditions: [] })} aria-invalid={!!errors.class}>
                    <option value="">{t('report.pick')}</option>
                    {classes.map((c) => (
                      <option key={c.name} value={c.name}>
                        {c.title}
                      </option>
                    ))}
                  </select>
                  {err('class')}
                </label>
                <div className="rep-field rep-span-2">
                  <span>{t('report.type')}</span>
                  <div className="segmented" role="radiogroup" aria-label={t('report.type')}>
                    {(['grouped', 'list'] as const).map((type) => (
                      <button key={type} type="button" role="radio" aria-checked={r.type === type} className={r.type === type ? 'is-on' : undefined}
                        onClick={() => set({ type, chart: type === 'list' ? 'table' : groupField?.kind === 'date' ? 'line' : 'bar', limit: type === 'list' ? 200 : 15 })}>
                        {t(`report.type.${type}` as MessageKey)}
                      </button>
                    ))}
                  </div>
                </div>
              </div>

              {cls && r.type === 'grouped' && (
                <fieldset className="rep-section">
                  <legend>{t('report.grouping')}</legend>
                  <div className="rep-grid">
                    <label className="rep-field">
                      <span>{t('report.groupBy')}</span>
                      <select className="input" value={r.groupBy ?? ''} aria-invalid={!!errors.groupBy}
                        onChange={(e) => {
                          const f = byName(e.target.value);
                          set({ groupBy: e.target.value, bucket: f?.kind === 'date' ? r.bucket ?? 'month' : null, chart: f?.kind === 'date' ? 'line' : r.chart === 'line' ? 'bar' : r.chart, sort: f?.kind === 'date' ? 'label' : 'value' });
                        }}>
                        <option value="">{t('report.pick')}</option>
                        {fields.filter((f) => f.group).map((f) => (
                          <option key={f.name} value={f.name}>
                            {fieldLabel(f)}
                          </option>
                        ))}
                      </select>
                      {err('groupBy')}
                    </label>
                    {groupField?.kind === 'date' && (
                      <label className="rep-field">
                        <span>{t('report.bucket')}</span>
                        <select className="input" value={r.bucket ?? 'month'} onChange={(e) => set({ bucket: e.target.value as 'month' | 'year' })}>
                          <option value="month">{t('report.bucket.month')}</option>
                          <option value="year">{t('report.bucket.year')}</option>
                        </select>
                      </label>
                    )}
                    <label className="rep-field">
                      <span>{t('report.metric')}</span>
                      <select className="input" value={r.metric} onChange={(e) => set({ metric: e.target.value as Report['metric'], metricField: e.target.value === 'count' ? null : r.metricField })}>
                        {(['count', 'sum', 'avg', 'min', 'max'] as const).map((m) => (
                          <option key={m} value={m}>
                            {t(`report.metric.${m}` as MessageKey)}
                          </option>
                        ))}
                      </select>
                    </label>
                    {r.metric !== 'count' && (
                      <label className="rep-field">
                        <span>{t('report.metricField')}</span>
                        <select className="input" value={r.metricField ?? ''} onChange={(e) => set({ metricField: e.target.value || null })} aria-invalid={!!errors.metricField}>
                          <option value="">{t('report.pick')}</option>
                          {fields.filter((f) => f.metric).map((f) => (
                            <option key={f.name} value={f.name}>
                              {f.title}
                            </option>
                          ))}
                        </select>
                        {err('metricField')}
                      </label>
                    )}
                    <div className="rep-field">
                      <span>{t('report.chart')}</span>
                      <div className="segmented" role="radiogroup" aria-label={t('report.chart')}>
                        {(['bar', 'line', 'table'] as const).map((c) => (
                          <button key={c} type="button" role="radio" aria-checked={r.chart === c} className={r.chart === c ? 'is-on' : undefined} onClick={() => set({ chart: c })}>
                            {t(`report.chart.${c}` as MessageKey)}
                          </button>
                        ))}
                      </div>
                    </div>
                    <label className="rep-field">
                      <span>{t('report.sort')}</span>
                      <select className="input" value={r.sort} onChange={(e) => set({ sort: e.target.value as 'value' | 'label' })}>
                        <option value="value">{t('report.sort.value')}</option>
                        <option value="label">{t('report.sort.label')}</option>
                      </select>
                    </label>
                    <label className="rep-field">
                      <span>{t('report.limit')}</span>
                      <input className="input" type="number" min={3} max={100} value={r.limit ?? 15} onChange={(e) => set({ limit: Number(e.target.value) })} />
                    </label>
                  </div>
                </fieldset>
              )}

              {cls && r.type === 'list' && (
                <fieldset className="rep-section">
                  <legend>{t('report.columns')}</legend>
                  <div className="rep-columns" role="group" aria-label={t('report.columns')}>
                    {fields.map((f) => {
                      const on = r.columns?.includes(f.name) ?? false;
                      return (
                        <label key={f.name} className={`rep-col${on ? ' is-on' : ''}`}>
                          <input type="checkbox" checked={on} onChange={() => set({ columns: on ? r.columns!.filter((c) => c !== f.name) : [...(r.columns ?? []), f.name] })} />
                          {fieldLabel(f)}
                        </label>
                      );
                    })}
                  </div>
                  {err('columns')}
                  <div className="rep-grid">
                    <label className="rep-field">
                      <span>{t('report.sortBy')}</span>
                      <select className="input" value={r.sortBy} onChange={(e) => set({ sortBy: e.target.value })}>
                        {fields.filter((f) => !['relation', 'multi', 'gallery'].includes(f.kind)).map((f) => (
                          <option key={f.name} value={f.name}>
                            {fieldLabel(f)}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label className="rep-field">
                      <span>{t('report.sortDir')}</span>
                      <select className="input" value={r.sortDir} onChange={(e) => set({ sortDir: e.target.value as 'asc' | 'desc' })}>
                        <option value="asc">{t('report.sortDir.asc')}</option>
                        <option value="desc">{t('report.sortDir.desc')}</option>
                      </select>
                    </label>
                    <label className="rep-field">
                      <span>{t('report.rows')}</span>
                      <input className="input" type="number" min={10} max={1000} value={r.limit ?? 200} onChange={(e) => set({ limit: Number(e.target.value) })} />
                    </label>
                  </div>
                </fieldset>
              )}

              {cls && (
                <fieldset className="rep-section">
                  <legend>{t('report.conditions')}</legend>
                  {r.conditions.length === 0 && <p className="muted small">{t('report.noConditions')}</p>}
                  {r.conditions.map((c, i) => {
                    const f = byName(c.field);
                    return (
                      <div key={i} className="rep-cond">
                        <select className="input input-sm" aria-label={t('report.field')} value={c.field}
                          onChange={(e) => setCondition(i, { field: e.target.value, op: byName(e.target.value)?.operators[0] ?? 'eq', value: '' })}>
                          {fields.map((x) => (
                            <option key={x.name} value={x.name}>
                              {fieldLabel(x)}
                            </option>
                          ))}
                        </select>
                        <select className="input input-sm" aria-label={t('report.operator')} value={c.op} onChange={(e) => setCondition(i, { op: e.target.value })}>
                          {(f?.operators ?? []).map((op) => (
                            <option key={op} value={op}>
                              {t(`report.op.${op}` as MessageKey)}
                            </option>
                          ))}
                        </select>
                        {!OPS_WITHOUT_VALUE.includes(c.op) &&
                          (f?.options ? (
                            <select className="input input-sm" aria-label={t('report.value')} value={c.value ?? ''} onChange={(e) => setCondition(i, { value: e.target.value })}>
                              <option value="">{t('report.pick')}</option>
                              {Object.entries(f.options).map(([v, l]) => (
                                <option key={v} value={v}>
                                  {l}
                                </option>
                              ))}
                            </select>
                          ) : (
                            <input className="input input-sm" aria-label={t('report.value')} type={f?.kind === 'date' ? 'date' : f?.kind === 'number' ? 'number' : 'text'} value={c.value ?? ''}
                              onChange={(e) => setCondition(i, { value: e.target.value })} />
                          ))}
                        <button type="button" className="icon-btn" aria-label={t('report.removeCondition')} onClick={() => set({ conditions: r.conditions.filter((_, j) => j !== i) })}>
                          ×
                        </button>
                        {errors[`conditions.${i}`] && <div className="field-error rep-cond-error">{errors[`conditions.${i}`]}</div>}
                      </div>
                    );
                  })}
                  <div className="rep-cond-tools">
                    <button type="button" className="btn btn-sm" disabled={r.conditions.length >= 10}
                      onClick={() => set({ conditions: [...r.conditions, { field: fields[0]?.name ?? '', op: fields[0]?.operators[0] ?? 'eq', value: '' }] })}>
                      <Icon name="plus" size={14} /> {t('report.addCondition')}
                    </button>
                    <label className="check check-inline">
                      <input type="checkbox" checked={r.publishedOnly} onChange={(e) => set({ publishedOnly: e.target.checked })} />
                      <span>{t('report.publishedOnly')}</span>
                    </label>
                    <label className="check check-inline">
                      <input type="checkbox" checked={r.includeVariants} onChange={(e) => set({ includeVariants: e.target.checked })} />
                      <span>{t('report.includeVariants')}</span>
                    </label>
                  </div>
                </fieldset>
              )}

              {errors._ && (
                <div className="banner banner-error" role="alert">
                  {errors._}
                </div>
              )}
              {preview && (
                <div className="banner rep-preview" role="status">
                  {preview.type === 'grouped'
                    ? t('report.previewGrouped', { total: number(preview.total), groups: number(preview.groups) })
                    : t('report.previewList', { total: number(preview.total) })}
                </div>
              )}
            </div>
          )}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={runPreview} disabled={!cls || previewing}>
              {previewing ? t('report.running') : t('report.preview')}
            </button>
            <span className="grow" />
            <Dialog.Close className="btn">{t('common.cancel')}</Dialog.Close>
            <button type="button" className="btn btn-primary" onClick={submit} disabled={save.isPending || !cls}>
              {save.isPending ? t('detail.saving') : t('detail.save')}
            </button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
