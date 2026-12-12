import { useState } from 'react';
import { fileSize } from './format';
import { DamIcon } from './icons';
import { useDamText } from './text';
import type { useUploadQueue } from './useUploadQueue';

type Queue = ReturnType<typeof useUploadQueue>;

/** The running upload: one row per file with progress and cancel; duplicates ask what to do. */
export function UploadList({ queue }: { queue: Queue }) {
  const d = useDamText();
  const [forAll, setForAll] = useState(false);
  if (!queue.items.length) return null;
  const active = queue.items.filter((i) => i.status === 'queued' || i.status === 'uploading').length;
  const dupes = queue.items.filter((i) => i.status === 'duplicate').length;

  return (
    <section className="dam-uploads" aria-label={d('uploading', { n: queue.items.length })}>
      <div className="dam-uploads-head">
        <strong>{d('uploading', { n: queue.items.length })}</strong>
        <span className="grow" />
        {queue.busy
          ? <button type="button" className="btn btn-sm" onClick={queue.cancelAll}>{d('cancelAll')}</button>
          : <button type="button" className="icon-btn" aria-label={d('detail.close')} onClick={queue.clear}><DamIcon name="x" /></button>}
      </div>
      <ul aria-live="polite">
        {queue.items.map((u) => (
          <li key={u.key} className={`dam-upload is-${u.status}`}>
            <div className="dam-upload-row">
              <span className="dam-upload-name" title={u.path ? `${u.path}/${u.name}` : u.name}>{u.path && <span className="muted">{u.path}/</span>}{u.name}</span>
              <span className="dam-upload-size muted small">{fileSize(u.size)}</span>
              <span className="dam-upload-state small">
                {u.status === 'uploading' && `${Math.round(u.share * 100)}%`}
                {u.status === 'processing' && <span className="muted" title={d('processingHint')}>{d('processing')}</span>}
                {u.status === 'done' && <span className="dam-ok">✓</span>}
                {u.status === 'cancelled' && d('cancelled')}
                {u.status === 'skipped' && d('skipped')}
                {u.status === 'error' && <span className="form-error">{u.error}</span>}
              </span>
              {(u.status === 'queued' || u.status === 'uploading') && (
                <button type="button" className="icon-btn" aria-label={d('cancelUpload', { name: u.name })} title={d('cancelUpload', { name: u.name })} onClick={() => queue.cancel(u.key)}>
                  <DamIcon name="x" size={14} />
                </button>
              )}
            </div>
            {(u.status === 'uploading' || u.status === 'queued') && <progress max={1} value={u.share} aria-label={u.name} />}
            {u.status === 'processing' && <progress aria-label={u.name} />}
            {u.status === 'duplicate' && (
              <div className="dam-dup" role="alertdialog" aria-label={d('dupTitle')}>
                <p className="small"><strong>{d('dupTitle')}.</strong> {d('dupBody', { name: u.name })}</p>
                <ul className="dam-dup-list">
                  {(u.duplicates ?? []).map((x) => (
                    <li key={x.id}>
                      <span className="dam-mini">{x.thumbnail ? <img src={x.thumbnail} alt="" /> : <DamIcon name="file" />}</span>
                      <span className="mono small">{x.path}</span>
                    </li>
                  ))}
                </ul>
                <div className="inline">
                  <button type="button" className="btn btn-sm" onClick={() => queue.answer(u.key, 'skip', forAll)}>{d('dupSkip')}</button>
                  <button type="button" className="btn btn-sm btn-primary" onClick={() => queue.answer(u.key, 'keep', forAll)}>{d('dupKeep')}</button>
                  {(dupes > 1 || active > 0) && (
                    <label className="check small"><input type="checkbox" checked={forAll} onChange={(e) => setForAll(e.target.checked)} /> {d('dupAll')}</label>
                  )}
                </div>
              </div>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}
