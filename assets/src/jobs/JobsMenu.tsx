import { useEffect, useRef, useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { useCancelJob, useJobs } from '../api/hooks';
import type { Job } from '../api/types';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';

const active = (j: Job) => j.status === 'queued' || j.status === 'running';
const downloadUrl = (j: Job) => `${bootstrap.apiBase}/jobs/${j.id}/download`;

/** Top bar entry for background jobs, with a toast when one of them finishes. */
export function JobsMenu() {
  const i18n = useI18n();
  const { t, number } = i18n;
  const jobs = useJobs();
  const cancel = useCancelJob();
  const [toasts, setToasts] = useState<Job[]>([]);
  const seen = useRef<Map<number, string> | null>(null);

  useEffect(() => {
    if (!jobs.data) return;
    const before = seen.current;
    seen.current = new Map(jobs.data.map((j) => [j.id, j.status]));
    if (!before) return; // first load: no toasts for old jobs
    const finished = jobs.data.filter((j) => !active(j) && (before.get(j.id) === 'queued' || before.get(j.id) === 'running'));
    if (finished.length) setToasts((list) => [...finished, ...list].slice(0, 4));
  }, [jobs.data]);

  useEffect(() => {
    if (!toasts.length) return;
    const timer = window.setTimeout(() => setToasts((list) => list.slice(0, -1)), 8000);
    return () => window.clearTimeout(timer);
  }, [toasts]);

  const running = jobs.data?.filter(active).length ?? 0;
  const title = (j: Job) => [t(`job.type.${j.type}` as MessageKey), j.label].filter(Boolean).join(' · ');
  // asset jobs have no class; their problems link to the asset library
  const errorLink = (j: Job, id: number) =>
    j.payload.className ? `${bootstrap.basePath}/classes/${encodeURIComponent(j.payload.className)}/${id}`
      // an upload job's error names the target folder
      : j.type === 'asset_upload' ? `${bootstrap.basePath}/assets?folder=${id}` : `${bootstrap.basePath}/assets?asset=${id}`;

  return (
    <>
      <Popover.Root>
        <Popover.Trigger className={`jobs-btn${running ? ' is-running' : ''}`} aria-label={t('job.title')}>
          <span aria-hidden>⇅</span> <span className="jobs-label">{t('job.title')}</span>
          {running > 0 && <span className="jobs-count">{running}</span>}
        </Popover.Trigger>
        <Popover.Portal>
          <Popover.Content className="popover jobs-pop" align="end" sideOffset={8} collisionPadding={12}>
            <div className="jobs-head">{t('job.recent')}</div>
            {!jobs.data?.length && <div className="muted">{t('job.none')}</div>}
            <ul className="jobs-list">
              {jobs.data?.map((j) => (
                <li key={j.id} className={`job job-${j.status}`}>
                  <div className="job-line">
                    <strong>{title(j)}</strong>
                    <span className={`job-status job-status-${j.status}`}>{t(`job.status.${j.status}` as MessageKey)}</span>
                  </div>
                  <div className="job-progress" role="progressbar" aria-valuemin={0} aria-valuemax={j.total} aria-valuenow={j.processed}>
                    <span style={{ width: `${j.total ? (j.processed / j.total) * 100 : 0}%` }} />
                  </div>
                  <div className="job-line small muted">
                    <span>
                      {number(j.processed)} / {number(j.total)}
                      {j.failed > 0 && <span className="job-failed"> · {t('job.failedCount', { count: number(j.failed) })}</span>}
                    </span>
                    <span>{i18n.relative(new Date(j.created * 1000).toISOString())}</span>
                  </div>
                  {j.message && <div className="field-error">{j.message}</div>}
                  {j.errors.length > 0 && (
                    <details className="job-errors">
                      <summary>{t('job.showErrors')}</summary>
                      <ul>
                        {j.errors.slice(0, 20).map((e, i) => (
                          <li key={i}>
                            <a href={errorLink(j, e.id)}>#{e.id}</a> {e.message}
                          </li>
                        ))}
                      </ul>
                    </details>
                  )}
                  <div className="job-actions">
                    {active(j) && (
                      <button type="button" className="btn btn-sm" onClick={() => cancel.mutate(j.id)}>
                        {t('common.cancel')}
                      </button>
                    )}
                    {j.status === 'done' && j.file && (
                      <a className="btn btn-sm btn-primary" href={downloadUrl(j)}>
                        {t('export.download')}
                      </a>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>

      <div className="toast-stack" aria-live="polite">
        {toasts.map((j) => (
          <div key={j.id} className={`toast toast-${j.status === 'done' && !j.failed ? 'ok' : 'warn'}`}>
            <div>
              <strong>{title(j)}</strong>
              <div className="small">
                {j.status === 'done'
                  ? j.failed
                    ? t('job.toastPartial', { ok: number(j.processed - j.failed), failed: number(j.failed) })
                    : t('job.toastDone', { count: number(j.processed) })
                  : t(`job.status.${j.status}` as MessageKey)}
              </div>
            </div>
            {j.status === 'done' && j.file && (
              <a className="btn btn-sm btn-primary" href={downloadUrl(j)}>
                {t('export.download')}
              </a>
            )}
            <button type="button" className="icon-btn" aria-label={t('common.close')} onClick={() => setToasts((l) => l.filter((x) => x.id !== j.id))}>
              ×
            </button>
          </div>
        ))}
      </div>
    </>
  );
}
