import { useState } from 'react';
import { useI18n } from '../i18n';
import { ErrorState } from '../components/States';
import { fetchBackup, useBackups } from './api';
import { useClassText, type ClassKey } from './text';
import type { ClassDocument } from './types';

export function BackupsPane({ classId, onLoad }: { classId: string; onLoad: (doc: ClassDocument, date: string) => void }) {
  const { c } = useClassText();
  const { date, relative } = useI18n();
  const backups = useBackups(classId);
  const [busy, setBusy] = useState<number | null>(null);

  if (backups.isError) return <ErrorState message={backups.error.message} onRetry={() => backups.refetch()} />;
  return (
    <div className="stack">
      <p className="muted">{c('backups.hint')}</p>
      {backups.data?.length === 0 && <p className="state">{c('backups.empty')}</p>}
      {!!backups.data?.length && (
        <table className="ce-table">
          <thead>
            <tr>
              <th scope="col">{c('backups.col.date')}</th>
              <th scope="col">{c('backups.col.user')}</th>
              <th scope="col">{c('backups.col.reason')}</th>
              <th scope="col">{c('create.name')}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {backups.data.map((b) => (
              <tr key={b.id}>
                <td><span title={date(b.date, true)}>{relative(b.date)}</span></td>
                <td>{b.user ?? '—'}</td>
                <td>{c(`backups.reason.${b.reason}` as ClassKey)}</td>
                <td className="mono">{b.name}</td>
                <td>
                  <button type="button" className="btn btn-sm" disabled={busy !== null}
                    onClick={() => { setBusy(b.id); fetchBackup(classId, b.id).then((d) => onLoad(d, date(b.date, true))).finally(() => setBusy(null)); }}>
                    {c('backups.load')}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </div>
  );
}
