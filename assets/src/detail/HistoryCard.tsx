import { useEffect, useState } from 'react';
import type { DetailPayload, VersionEntry, WorkflowInfo } from '../api/types';
import { useVersionDiff, useVersions } from '../api/hooks';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { getFieldTypeUi, resolveFieldUi, Empty } from '../fields/registry';
import { SectionHead } from './SectionHead';
import { catlynIcon } from '../components/catlynIcons';

interface Props {
  payload: DetailPayload;
  workflows: WorkflowInfo[];
  locale: string;
  /** Publish or unpublish; missing when the user may do neither. */
  onPublish?: (published: boolean) => void;
  busy?: boolean;
}

/** Workflow stepper, owner and publication, then the versions with a diff of any one against the one before. */
export function HistoryCard({ payload, workflows, locale, onPublish, busy }: Props) {
  const i18n = useI18n();
  const { t } = i18n;
  const obj = payload.object;
  const canVersions = payload.permissions.versions;
  const versions = useVersions(obj.id!, canVersions);
  const list = versions.data?.versions ?? [];
  const [selected, setSelected] = useState<number | null>(null);
  const [showAll, setShowAll] = useState(false);

  // the last save is open by default
  useEffect(() => {
    if (selected === null && list.length >= 2) setSelected(list[0].id);
  }, [list, selected]);
  const index = list.findIndex((v) => v.id === selected);
  const previous = index >= 0 ? list[index + 1] : undefined;
  const diff = useVersionDiff(obj.id!, previous?.id ?? null, previous ? selected : null, locale);
  const shown = showAll ? list : list.slice(0, 8);
  const note = workflows.find((w) => w.note)?.note;

  const show = (field: string, value: unknown) => {
    const f = payload.fields[field];
    if (!f) return String(value ?? '');
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && !value.length)) return <Empty i18n={i18n} />;
    const ui = getFieldTypeUi(f.type);
    return ui?.view ? ui.view({ value, field: f, i18n, className: obj.className, locale }) : resolveFieldUi(f).cell({ value, field: f, i18n });
  };
  const when = (ts: number) => i18n.date(new Date(ts * 1000).toISOString(), true);

  return (
    <section id="section-_history" className="detail-section" aria-labelledby="h-_history">
      <SectionHead id="_history" icon={catlynIcon('history')} title={t(workflows.length ? 'history.title' : 'history.titleNoWorkflow')} sub={workflows.length ? t('history.subWorkflow') : t('history.sub')} />
      <div className="section-body">
        {workflows.map((w) => {
          const activeIndex = w.places.findIndex((p) => p.active);
          return (
            <div key={w.name} className="stepper-wrap">
              {workflows.length > 1 && <div className="muted small">{w.label}</div>}
              <ol className="stepper" aria-label={w.label}>
                {w.places.map((p, i) => {
                  const state = p.active ? 'is-active' : i < activeIndex ? 'is-done' : '';
                  return (
                    <li key={p.place} className={state} aria-current={p.active ? 'step' : undefined}>
                      <span className="step-dot" style={p.active && p.color ? { background: p.color, borderColor: p.color } : undefined}>
                        {state === 'is-done' ? <Icon name="check" size={12} strokeWidth={2.6} /> : p.active ? i + 1 : null}
                      </span>
                      <span className="step-label">{p.label}</span>
                    </li>
                  );
                })}
              </ol>
            </div>
          );
        })}

        <div className="field-grid cols-2 status-facts">
          <div className="field-row">
            <div className="field-label">{t('history.owner')}</div>
            <div className="field-value">{obj.owner ?? <Empty i18n={i18n} />}</div>
          </div>
          <div className="field-row">
            <div className="field-label">{t('history.publication')}</div>
            <div className="field-value">
              <span className={`pill ${obj.published ? 'pill-on' : 'pill-off'}`}>{obj.published ? t('value.published') : t('value.draft')}</span>
            </div>
          </div>
          {workflows.length > 0 && (
            <div className="field-row is-wide">
              <div className="field-label">{t('history.reviewNote')}</div>
              <div className="field-value">
                {note ? (
                  <>
                    <span className="view-multiline">{note.text}</span>
                    <div className="muted small">
                      {note.title}
                      {note.user ? ` · ${note.user}` : ''} · {i18n.relative(new Date(note.date * 1000).toISOString())}
                    </div>
                  </>
                ) : (
                  <Empty i18n={i18n} />
                )}
              </div>
            </div>
          )}
        </div>
        {onPublish && (
          <div className="status-actions">
            <button type="button" className="btn btn-sm" disabled={busy} onClick={() => onPublish(!obj.published)}>
              <Icon name={obj.published ? 'unpublish' : 'publish'} size={14} /> {obj.published ? t('detail.unpublish') : t('detail.publish')}
            </button>
          </div>
        )}

        <h3 className="subhead">{t('history.versions')}</h3>
        {!canVersions ? (
          <p className="muted">{t('history.noPermission')}</p>
        ) : !list.length ? (
          versions.data ? <p className="muted">{t('history.none')}</p> : <div className="skeleton-row" />
        ) : (
          <ol className="timeline">
            {shown.map((v, i) => (
              <TimelineRow
                key={v.id}
                v={v}
                first={i === list.length - 1}
                open={selected === v.id}
                canCompare={i < list.length - 1}
                when={when(v.date)}
                onToggle={() => setSelected(selected === v.id ? -1 : v.id)}
              >
                {selected === v.id && previous && (
                  <div className="diff">
                    {diff.isLoading ? (
                      <div className="skeleton-row" />
                    ) : diff.isError ? (
                      <div className="form-error">{diff.error.message}</div>
                    ) : !diff.data?.length ? (
                      <p className="muted small">{t('history.noChanges')}</p>
                    ) : (
                      <table className="cfg-table diff-table">
                        <thead>
                          <tr>
                            <th>{t('settings.field')}</th>
                            <th>{t('history.beforeN', { n: previous.versionCount })}</th>
                            <th>{t('history.afterN', { n: v.versionCount })}</th>
                          </tr>
                        </thead>
                        <tbody>
                          {diff.data.map((c) => (
                            <tr key={`${c.field}-${c.locale}`}>
                              <td>
                                <strong>{payload.fields[c.field]?.title ?? c.field}</strong>
                                {c.locale && <span className="badge badge-locale">{c.locale.toUpperCase()}</span>}
                              </td>
                              <td className="diff-old">{show(c.field, c.from)}</td>
                              <td className="diff-new">{show(c.field, c.to)}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    )}
                  </div>
                )}
              </TimelineRow>
            ))}
            {list.length > shown.length && (
              <li className="timeline-more">
                <button type="button" className="btn btn-ghost btn-sm" onClick={() => setShowAll(true)}>
                  {t('history.showAll', { count: list.length })}
                </button>
              </li>
            )}
          </ol>
        )}
      </div>
    </section>
  );
}

function TimelineRow({
  v,
  first,
  open,
  canCompare,
  when,
  onToggle,
  children,
}: {
  v: VersionEntry;
  first: boolean;
  open: boolean;
  canCompare: boolean;
  when: string;
  onToggle: () => void;
  children: React.ReactNode;
}) {
  const { t } = useI18n();
  return (
    <li className={`timeline-row${v.public ? ' is-public' : ''}${open ? ' is-open' : ''}`}>
      <span className="timeline-dot" aria-hidden />
      <div className="timeline-main">
        <div className="timeline-line">
          <span>
            <strong>{v.user ?? t('history.someone')}</strong> {first ? t('history.created') : t('history.saved', { n: v.versionCount })}
            {v.note && <span className="muted"> · {v.note}</span>}
            {v.public && <span className="pill pill-on pill-xs">{t('history.published')}</span>}
            {v.autoSave && <span className="pill pill-xs">{t('history.autosave')}</span>}
          </span>
          <span className="timeline-when muted small">{when}</span>
          {canCompare && (
            <button type="button" className="btn btn-ghost btn-sm" aria-expanded={open} onClick={onToggle}>
              <Icon name="compare" size={14} /> {t('history.compare')}
            </button>
          )}
        </div>
        {children}
      </div>
    </li>
  );
}
