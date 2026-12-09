import { useState, type ChangeEvent } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { api } from '../api/client';
import { fieldErrors, useToast } from '../access/ui';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';

export interface TransferChange { section: 'settings' | 'channels' | 'classes' | 'completeness'; name: string; action: 'added' | 'removed' | 'changed' }
export interface TransferResult { changes: TransferChange[]; skipped: string[]; rebuilt: number; pending: number; applied: boolean }

function useTransfer() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ yaml, apply }: { yaml: string; apply: boolean }) =>
      api<TransferResult>(apply ? '/settings/transfer' : '/settings/transfer/preview', { method: 'POST', body: JSON.stringify({ yaml }) }),
    // an import can change anything cached about settings and classes
    onSuccess: (r) => { if (r.applied) qc.invalidateQueries(); },
  });
}

/** Download the workspace configuration as YAML, or load such a file: preview first, then apply. */
export function ConfigTransfer() {
  const { t } = useI18n();
  const transfer = useTransfer();
  const toast = useToast();
  const [file, setFile] = useState<{ name: string; yaml: string } | null>(null);
  const [preview, setPreview] = useState<TransferResult | null>(null);

  const choose = async (e: ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0];
    setPreview(null);
    transfer.reset();
    if (!f) { setFile(null); return; }
    const yaml = await f.text();
    setFile({ name: f.name, yaml });
    transfer.mutate({ yaml, apply: false }, { onSuccess: setPreview });
  };
  const apply = () => {
    if (!file) return;
    transfer.mutate({ yaml: file.yaml, apply: true }, {
      onSuccess: (r) => {
        setPreview(null);
        setFile(null);
        toast.show(r.pending ? t('settings.transfer.appliedPending', { count: r.pending }) : t('settings.transfer.applied'));
      },
    });
  };
  const errors = Object.entries(fieldErrors(transfer.error));
  const shown = preview ?? (transfer.data?.applied ? transfer.data : null);

  return (
    <div className="card-block ws-form">
      <section className="ws-setting">
        <span className="ws-setting-label">{t('settings.transfer.export')}</span>
        <small className="muted">{t('settings.transfer.exportHint')}</small>
        <a className="btn xfer-btn" href={`${bootstrap.apiBase}/settings/transfer`} download>{t('settings.transfer.download')}</a>
      </section>

      <section className="ws-setting">
        <span className="ws-setting-label">{t('settings.transfer.import')}</span>
        <small className="muted">{t('settings.transfer.importHint')}</small>
        <label htmlFor="xfer-file" className="small">{t('settings.transfer.file')}</label>
        <input id="xfer-file" type="file" accept=".yaml,.yml,application/yaml,text/yaml" onChange={choose} key={file ? 'set' : 'empty'} />
        {transfer.isPending && <p className="muted">{t('list.loading')}</p>}
        {errors.length > 0 && (
          <ul className="form-error xfer-errors" role="alert">
            {errors.map(([key, message]) => <li key={key}>{key === 'file' ? message : `${key}: ${message}`}</li>)}
          </ul>
        )}
        {transfer.isError && errors.length === 0 && <p className="form-error" role="alert">{transfer.error.message}</p>}
      </section>

      {shown && <TransferSummary result={shown} />}

      {preview && file && (
        <div className="ws-actions">
          <button type="button" className="btn" onClick={() => { setPreview(null); setFile(null); transfer.reset(); }}>{t('settings.discard')}</button>
          <button type="button" className="btn btn-primary" disabled={transfer.isPending || preview.changes.length === 0} onClick={apply}>
            {t('settings.transfer.apply')}
          </button>
        </div>
      )}
      {toast.node}
    </div>
  );
}

function TransferSummary({ result }: { result: TransferResult }) {
  const { t } = useI18n();
  return (
    <section className="ws-setting" aria-live="polite">
      <span className="ws-setting-label">{t(result.applied ? 'settings.transfer.done' : 'settings.transfer.preview')}</span>
      {result.changes.length === 0 ? (
        <p className="muted">{t('settings.transfer.noChanges')}</p>
      ) : (
        <table className="cfg-table">
          <thead>
            <tr><th>{t('settings.transfer.section')}</th><th>{t('settings.transfer.name')}</th><th>{t('settings.transfer.action')}</th></tr>
          </thead>
          <tbody>
            {result.changes.map((c) => (
              <tr key={`${c.section}|${c.name}`}>
                <td>{t(`settings.transfer.section.${c.section}` as MessageKey)}</td>
                <td><code>{c.name}</code></td>
                <td><span className={`tag tag-xs xfer-${c.action}`}>{t(`settings.transfer.action.${c.action}` as MessageKey)}</span></td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {result.skipped.length > 0 && <p className="muted">{t('settings.transfer.skipped', { names: result.skipped.join(', ') })}</p>}
    </section>
  );
}
