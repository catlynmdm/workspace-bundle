import { useEffect, useState } from 'react';
import { Link } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import type { DetailAsset } from '../api/types';
import { downloadUrl } from '../dam/api';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';

export function formatSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/**
 * Full-size view of one image, or of a set with previous / next.
 * Shows the original file and links to the asset in the library.
 */
export function ImagePreview({ items, index, onClose }: { items: DetailAsset[]; index: number | null; onClose: () => void }) {
  const { t } = useI18n();
  const [at, setAt] = useState(index ?? 0);
  const [loaded, setLoaded] = useState(false);
  useEffect(() => {
    if (index !== null) setAt(index);
  }, [index]);
  useEffect(() => setLoaded(false), [at]);

  const open = index !== null && items.length > 0;
  const asset = items[Math.min(at, items.length - 1)];
  const many = items.length > 1;
  const go = (by: number) => setAt((i) => (i + by + items.length) % items.length);

  useEffect(() => {
    if (!open || !many) return;
    const key = (e: KeyboardEvent) => {
      if (e.key === 'ArrowLeft') go(-1);
      if (e.key === 'ArrowRight') go(1);
    };
    window.addEventListener('keydown', key);
    return () => window.removeEventListener('keydown', key);
  });

  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay lightbox-overlay" />
        {asset && (
          <Dialog.Content className="lightbox" aria-describedby={undefined}>
            <header className="lightbox-head">
              <div className="lightbox-name">
                <Dialog.Title className="lightbox-title" title={asset.path}>{asset.filename}</Dialog.Title>
                <span className="muted small">
                  {asset.width && asset.height ? `${asset.width} × ${asset.height} · ` : ''}
                  {formatSize(asset.size)}
                  {many ? ` · ${at + 1} / ${items.length}` : ''}
                </span>
              </div>
              <Link className="btn btn-sm" to={`/assets/${asset.id}`} onClick={onClose}>
                <Icon name="assets" size={14} /> {t('preview.openAsset')}
              </Link>
              <a className="btn btn-sm" href={downloadUrl(asset.id, true)} target="_blank" rel="noreferrer">
                <Icon name="external" size={14} /> {t('preview.original')}
              </a>
              <a className="btn btn-sm btn-icon" href={downloadUrl(asset.id)} aria-label={t('preview.download')} title={t('preview.download')}>
                <Icon name="download" size={15} />
              </a>
              <Dialog.Close className="btn btn-sm btn-icon" aria-label={t('common.close')}>
                <Icon name="close" size={15} />
              </Dialog.Close>
            </header>
            <div className="lightbox-stage">
              {many && (
                <button type="button" className="lightbox-nav is-prev" aria-label={t('preview.previous')} onClick={() => go(-1)}>
                  <Icon name="arrowLeft" size={20} />
                </button>
              )}
              {!loaded && asset.thumbnail && <img className="lightbox-img is-placeholder" src={asset.thumbnail} alt="" />}
              <img
                key={asset.id}
                className={`lightbox-img${loaded ? '' : ' is-loading'}`}
                src={downloadUrl(asset.id, true)}
                alt={asset.filename}
                onLoad={() => setLoaded(true)}
              />
              {many && (
                <button type="button" className="lightbox-nav is-next" aria-label={t('preview.next')} onClick={() => go(1)}>
                  <Icon name="arrowRight" size={20} />
                </button>
              )}
            </div>
            {many && (
              <div className="lightbox-strip">
                {items.map((a, i) => (
                  <button key={a.id} type="button" className={i === at ? 'is-on' : undefined} aria-label={a.filename} onClick={() => setAt(i)}>
                    {a.thumbnail ? <img src={a.thumbnail} alt="" /> : null}
                  </button>
                ))}
              </div>
            )}
          </Dialog.Content>
        )}
      </Dialog.Portal>
    </Dialog.Root>
  );
}
