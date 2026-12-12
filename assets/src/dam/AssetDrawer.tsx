import { useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { downloadUrl, useAssetDetail, useDeleteAsset, useReplaceFile, useRestoreVersion, useUpdateAsset } from './api';
import { MetaInput, metaChanges, metaLabel, TagEditor } from './controls';
import { Flag } from '../components/Flag';
import { fileSize, iso } from './format';
import { DamIcon, typeIcon } from './icons';
import { useDamText, type DamKey } from './text';
import type { AssetDetail, MetaValue, Storage } from './types';

type Toast = { show: (m: string, warn?: boolean) => void };
type Tab = 'overview' | 'metadata' | 'renditions' | 'versions';

/** One asset in a side sheet: preview, metadata per language, tags, thumbnails, versions and where it is used. */
export function AssetDrawer({ id, toast, onClose }: { id: number; toast: Toast; onClose: () => void }) {
  const d = useDamText();
  const detail = useAssetDetail(id);
  // a stale link (the asset was deleted or moved out of reach): say so and leave the page usable
  const gone = detail.error instanceof ApiError && (detail.error.status === 404 || detail.error.status === 403);
  useEffect(() => {
    if (!gone) return;
    toast.show(d('assetGone'), true);
    onClose();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [gone]);
  if (gone) return null;
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dam-drawer" aria-describedby={undefined}>
          <div className="dam-drawer-head">
            <span className="dam-drawer-icon"><DamIcon name={typeIcon(detail.data?.type ?? 'unknown')} /></span>
            <Dialog.Title className="dialog-title">{detail.data?.filename ?? d('detail.title')}</Dialog.Title>
            {detail.data && <StorageMark kind={detail.data.storage} />}
            <Dialog.Close className="icon-btn" aria-label={d('detail.close')}><DamIcon name="x" /></Dialog.Close>
          </div>
          {detail.isLoading && <p className="state">{d('common.loading')}</p>}
          {detail.isError && <p className="banner banner-error">{detail.error.message}</p>}
          {detail.data && <Body key={detail.data.id} asset={detail.data} toast={toast} onClose={onClose} />}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

/** Cloud for object storage, a server for local disk: the PoC's mark on each file. */
export function StorageMark({ kind, size = 14 }: { kind: Storage; size?: number }) {
  const d = useDamText();
  const label = d(`storage.${kind}` as DamKey);
  return (
    <span className="dam-storage" title={label} aria-label={label} role="img">
      <DamIcon name={kind === 'local' ? 'server' : 'cloud'} size={size} />
    </span>
  );
}

function Body({ asset, toast, onClose }: { asset: AssetDetail; toast: Toast; onClose: () => void }) {
  const d = useDamText();
  const [tab, setTab] = useState<Tab>('overview');
  const tabs: { id: Tab; label: string; n?: number }[] = [
    { id: 'overview', label: d('detail.tab.overview') },
    { id: 'metadata', label: d('detail.tab.metadata') },
    ...(asset.type === 'image' ? [{ id: 'renditions' as Tab, label: d('detail.tab.renditions'), n: asset.thumbnails.length }] : []),
    { id: 'versions', label: d('detail.tab.versions'), n: asset.versions.length },
  ];
  return (
    <div className="dam-drawer-body">
      <Preview asset={asset} />
      <Actions asset={asset} toast={toast} onClose={onClose} />
      <div className="dam-tabs" role="tablist" aria-label={d('detail.title')}>
        {tabs.map((t) => (
          <button key={t.id} type="button" role="tab" id={`dam-tab-${t.id}`} aria-controls={`dam-panel-${t.id}`} aria-selected={tab === t.id}
            className={tab === t.id ? 'is-on' : ''} onClick={() => setTab(t.id)}>
            {t.label}
            {t.n !== undefined && <span className="dam-tab-n">{t.n}</span>}
          </button>
        ))}
      </div>
      <div role="tabpanel" id={`dam-panel-${tab}`} aria-labelledby={`dam-tab-${tab}`} className="dam-panel">
        {tab === 'overview' && <Overview asset={asset} toast={toast} onClose={onClose} />}
        {tab === 'metadata' && <MetadataTab asset={asset} toast={toast} />}
        {tab === 'renditions' && <Renditions asset={asset} />}
        {tab === 'versions' && <Versions asset={asset} toast={toast} />}
      </div>
    </div>
  );
}

export function Preview({ asset }: { asset: AssetDetail }) {
  const d = useDamText();
  const [zoom, setZoom] = useState(1);
  const alt = String(asset.metadata.find((f) => f.name === 'alt')?.values[''] ?? '');
  if (asset.type === 'image' && asset.preview) {
    // zoomed in, the full file is shown so details stay sharp
    const src = zoom > 1 ? downloadUrl(asset.id, true) : asset.preview;
    return (
      <div className="dam-preview is-image">
        <div className={`dam-zoom${zoom > 1 ? ' is-zoomed' : ''}`}>
          <img src={src} alt={alt} style={zoom > 1 ? { width: `${zoom * 100}%`, maxWidth: 'none', maxHeight: 'none' } : undefined}
            onDoubleClick={() => setZoom((z) => (z > 1 ? 1 : 2))} />
        </div>
        <div className="dam-zoombar" role="group" aria-label={d('detail.zoomIn')}>
          <button type="button" className="icon-btn" aria-label={d('detail.zoomOut')} title={d('detail.zoomOut')} disabled={zoom <= 1} onClick={() => setZoom((z) => Math.max(1, z / 1.5))}><DamIcon name="zoomOut" /></button>
          <span className="dam-zoomval" aria-live="polite">{Math.round(zoom * 100)}%</span>
          <button type="button" className="icon-btn" aria-label={d('detail.zoomIn')} title={d('detail.zoomIn')} disabled={zoom >= 6} onClick={() => setZoom((z) => Math.min(6, z * 1.5))}><DamIcon name="zoomIn" /></button>
          <button type="button" className="icon-btn" aria-label={d('detail.zoomFit')} title={d('detail.zoomFit')} disabled={zoom === 1} onClick={() => setZoom(1)}><DamIcon name="fit" /></button>
        </div>
      </div>
    );
  }
  return (
    <div className="dam-preview">
      {asset.type === 'video' ? <video src={downloadUrl(asset.id, true)} controls preload="metadata" />
        : asset.type === 'audio' ? <audio src={downloadUrl(asset.id, true)} controls />
        : asset.mimetype === 'application/pdf' ? <iframe src={downloadUrl(asset.id, true)} title={asset.filename} />
        : <div className="dam-nopreview"><DamIcon name={typeIcon(asset.type)} size={40} /><span>{d('detail.noPreview')}</span></div>}
    </div>
  );
}

const absolute = (url: string) => new URL(url, window.location.origin).toString();

export function Actions({ asset, toast, onClose }: { asset: AssetDetail; toast: Toast; onClose: () => void }) {
  const d = useDamText();
  const replace = useReplaceFile(asset.id);
  const remove = useDeleteAsset();
  const [confirm, setConfirm] = useState<null | 'plain' | 'inUse'>(null);
  const fileInput = useRef<HTMLInputElement>(null);
  const del = (force: boolean) => remove.mutate({ id: asset.id, force }, {
    onSuccess: () => { toast.show(d('detail.deleted', { name: asset.filename })); onClose(); },
    onError: (e) => (e instanceof ApiError && e.status === 409 ? setConfirm('inUse') : toast.show(e.message, true)),
  });
  return (
    <>
      <div className="dam-actions">
        <a className="btn btn-sm" href={downloadUrl(asset.id)} download><DamIcon name="download" /> {d('detail.download')}</a>
        <a className="btn btn-sm" href={downloadUrl(asset.id, true)} target="_blank" rel="noreferrer">{d('detail.open')}</a>
        <button type="button" className="btn btn-sm" onClick={() => void navigator.clipboard?.writeText(absolute(asset.publicUrl)).then(() => toast.show(d('detail.copied')))}>
          <DamIcon name="link" /> {d('detail.copyUrl')}
        </button>
        {asset.permissions.edit && (
          <>
            <button type="button" className="btn btn-sm" disabled={replace.isPending} onClick={() => fileInput.current?.click()}><DamIcon name="replace" /> {d('detail.replace')}</button>
            <input ref={fileInput} type="file" hidden aria-hidden tabIndex={-1} onChange={(e) => {
              const f = e.target.files?.[0];
              e.target.value = '';
              if (f) replace.mutate(f, { onSuccess: () => toast.show(d('detail.replaced')), onError: (x) => toast.show(x.message, true) });
            }} />
          </>
        )}
        <span className="grow" />
        {asset.permissions.delete && <button type="button" className="btn btn-sm btn-danger" onClick={() => setConfirm('plain')}>{d('detail.delete')}</button>}
      </div>
      {confirm && (
        <div className="banner banner-warn dam-confirm" role="alertdialog" aria-label={d('detail.delete')}>
          <p>{confirm === 'inUse' ? d('detail.inUse', { name: asset.filename, n: asset.usage.total }) : d('detail.deleteBody', { name: asset.filename })}</p>
          <div className="inline">
            <button type="button" className="btn btn-sm" onClick={() => setConfirm(null)}>{d('common.cancel')}</button>
            <button type="button" className="btn btn-sm btn-danger" disabled={remove.isPending} onClick={() => del(confirm === 'inUse')}>{d('delete')}</button>
          </div>
        </div>
      )}
    </>
  );
}

export function Overview({ asset, toast, onClose, parts = ['name', 'tags', 'info', 'usage'] }: { asset: AssetDetail; toast: Toast; onClose: () => void; parts?: ('name' | 'tags' | 'info' | 'usage')[] }) {
  const d = useDamText();
  const { date } = useI18n();
  const update = useUpdateAsset(asset.id);
  const [name, setName] = useState(asset.filename);
  useEffect(() => setName(asset.filename), [asset.filename]);
  const nameErr = update.error instanceof ApiError ? (update.error.body as { errors?: Record<string, string> } | undefined)?.errors?.name : undefined;

  return (
    <>
      {parts.includes('name') && <section className="dam-sec">
        <h3 className="dam-h">{d('detail.filename')}</h3>
        <form className="inline" onSubmit={(e) => { e.preventDefault(); update.mutate({ filename: name }, { onSuccess: (a) => toast.show(d('detail.renamed', { name: a.filename })) }); }}>
          <input className="input grow mono" aria-label={d('detail.filename')} value={name} disabled={!asset.permissions.rename} aria-invalid={!!nameErr} onChange={(e) => setName(e.target.value)} />
          {asset.permissions.rename && <button type="submit" className="btn btn-sm" disabled={name === asset.filename || update.isPending}>{d('detail.rename')}</button>}
        </form>
        {nameErr && <span className="form-error">{nameErr}</span>}
      </section>}

      {parts.includes('tags') && <section className="dam-sec">
        <h3 className="dam-h">{d('detail.tags')}</h3>
        <TagEditor label={d('detail.tags')} value={asset.tags} disabled={!asset.permissions.edit}
          onChange={(tags) => update.mutate({ tags: tags.map((t) => t.id) }, { onSuccess: () => toast.show(d('detail.tagsSaved')), onError: (e) => toast.show(e.message, true) })} />
      </section>}

      {parts.includes('info') && <section className="dam-sec">
        <h3 className="dam-h">{d('detail.info')}</h3>
        <dl className="dam-facts">
          <dt>{d('detail.folder')}</dt><dd className="mono">{asset.folder}</dd>
          <dt>{d('detail.mimetype')}</dt><dd>{asset.mimetype ?? '—'}</dd>
          <dt>{d('detail.size')}</dt><dd>{fileSize(asset.size)}</dd>
          {asset.dimensions && <><dt>{d('detail.dimensions')}</dt><dd>{asset.dimensions.width} × {asset.dimensions.height} px</dd></>}
          <dt>{d('detail.created')}</dt><dd>{asset.creationDate ? date(iso(asset.creationDate), true) : '—'}</dd>
          <dt>{d('detail.changed')}</dt><dd>{date(iso(asset.modificationDate), true)}</dd>
          <dt>{d('detail.storage')}</dt><dd className="inline-icon"><StorageMark kind={asset.storage} /> {d(`storage.${asset.storage}` as DamKey)}</dd>
          <dt>{d('detail.publicUrl')}</dt><dd className="mono dam-url" title={absolute(asset.publicUrl)}>{asset.publicUrl}</dd>
        </dl>
      </section>}

      {parts.includes('usage') && <section className="dam-sec">
        <h3 className="dam-h">{d('detail.usage')} <span className="muted">({asset.usage.total})</span></h3>
        {asset.usage.total === 0 && <p className="muted small">{d('detail.unused')}</p>}
        <ul className="dam-usage">
          {asset.usage.items.map((u) => (
            <li key={`${u.type}${u.id}`}>
              {u.type === 'object' && u.className
                ? <Link to={`/classes/${encodeURIComponent(u.className)}/${u.id}`} onClick={onClose}>{u.path}</Link>
                : <span className="mono">{u.path}</span>}
              {u.className && <span className="tag tag-xs">{u.className}</span>}
            </li>
          ))}
        </ul>
        {asset.usage.total > asset.usage.items.length && <p className="muted small">{d('detail.usageMore', { n: asset.usage.total - asset.usage.items.length })}</p>}
      </section>}
    </>
  );
}

export function MetadataTab({ asset, toast, embeddedList = true, onDone }: { asset: AssetDetail; toast: Toast; embeddedList?: boolean; onDone?: () => void }) {
  const d = useDamText();
  const { uiLocale } = useI18n();
  const update = useUpdateAsset(asset.id);
  const locales = bootstrap.locales ?? [];
  const [lang, setLang] = useState(locales.includes(uiLocale) ? uiLocale : '');
  const [edited, setEdited] = useState<Record<string, Record<string, MetaValue>>>({});
  const [filter, setFilter] = useState('');
  useEffect(() => setEdited({}), [asset]);
  const changes = metaChanges(asset.metadata, edited);
  const dirty = Object.keys(changes).length > 0;
  const errors = update.error instanceof ApiError ? (update.error.body as { errors?: Record<string, string> } | undefined)?.errors : undefined;
  const known: Record<string, string> = { title: d('detail.meta.title'), alt: d('detail.meta.alt'), copyright: d('detail.meta.copyright') };

  const groups = useMemo(() => {
    const map = new Map<string, typeof asset.metadata>();
    asset.metadata.forEach((f) => map.set(f.group ?? '', [...(map.get(f.group ?? '') ?? []), f]));
    return [...map.entries()];
  }, [asset.metadata]);
  const embedded = Object.entries(asset.embedded).filter(([k, v]) => !filter || `${k} ${v}`.toLowerCase().includes(filter.toLowerCase()));

  return (
    <>
      <section className="dam-sec">
        <div className="inline">
          <h3 className="dam-h grow">{d('detail.metadata')}</h3>
          <div className="dam-locales" role="tablist" aria-label={d('metaLanguage')}>
            <button type="button" role="tab" aria-selected={lang === ''} className={lang === '' ? 'is-on' : ''} onClick={() => setLang('')}>{d('allLanguages')}</button>
            {locales.map((l) => (
              <button key={l} type="button" role="tab" aria-selected={l === lang} className={l === lang ? 'is-on' : ''} onClick={() => setLang(l)}>
                <Flag locale={l} size={14} /> {l.toUpperCase()}
              </button>
            ))}
          </div>
        </div>
        {asset.metadata.length === 0 && <p className="muted small">{d('detail.noFields')}</p>}
        {groups.map(([group, fields]) => (
          <fieldset key={group} className="dam-metagroup">
            {groups.length > 1 && <legend>{group || d('detail.general')}</legend>}
            {fields.map((f) => {
              const key = f.localized ? lang : '';
              const value = edited[f.name]?.[key] ?? f.values[key];
              const inputId = `dam-meta-${f.name}`;
              const fallback = f.localized && lang && !value ? f.values[''] : undefined;
              return (
                <div key={f.name} className={`field${f.type === 'checkbox' ? ' field-check' : ''}`}>
                  <label htmlFor={inputId}>
                    {metaLabel(f.name, known)}{' '}
                    <span className="tag tag-xs">{f.localized ? (lang ? lang.toUpperCase() : d('allLanguages')) : d('allLanguages')}</span>
                  </label>
                  <MetaInput id={inputId} field={f} value={value} disabled={!asset.permissions.edit}
                    onChange={(v) => setEdited((e) => ({ ...e, [f.name]: { ...(e[f.name] ?? {}), [key]: v } }))} />
                  {fallback ? <small className="muted">{d('allLanguages')}: {String(fallback)}</small> : null}
                  {f.description && <small className="muted">{f.description}</small>}
                  {f.name === 'alt' && !f.description && <small className="muted">{d('detail.altHint')}</small>}
                  {errors?.[`metadata.${f.name}`] && <span className="form-error">{errors[`metadata.${f.name}`]}</span>}
                </div>
              );
            })}
          </fieldset>
        ))}
        {asset.permissions.edit && asset.metadata.length > 0 && (
          <div className="inline">
            <button type="button" className="btn btn-primary btn-sm" disabled={!dirty || update.isPending}
              onClick={() => update.mutate({ metadata: changes }, { onSuccess: () => { setEdited({}); toast.show(d('detail.saved')); onDone?.(); }, onError: (e) => !(e instanceof ApiError && e.status === 422) && toast.show(e.message, true) })}>
              {d('detail.save')}
            </button>
            {(dirty || onDone) && <button type="button" className="btn btn-sm" onClick={() => { setEdited({}); onDone?.(); }}>{d('common.cancel')}</button>}
          </div>
        )}
      </section>

      {embeddedList && <section className="dam-sec">
        <h3 className="dam-h">{d('detail.embedded')}</h3>
        {Object.keys(asset.embedded).length === 0 ? <p className="muted small">{d('detail.embeddedNone')}</p> : (
          <>
            <input className="input" type="search" placeholder={d('detail.embeddedFilter')} aria-label={d('detail.embeddedFilter')} value={filter} onChange={(e) => setFilter(e.target.value)} />
            <dl className="dam-facts dam-embedded">
              {embedded.map(([k, v]) => <div key={k} className="dam-fact"><dt>{k}</dt><dd>{v}</dd></div>)}
            </dl>
          </>
        )}
      </section>}
    </>
  );
}

/** Data the file carries itself (EXIF, IPTC, XMP), searchable. */
export function EmbeddedList({ asset }: { asset: AssetDetail }) {
  const d = useDamText();
  const [filter, setFilter] = useState('');
  const rows = Object.entries(asset.embedded).filter(([k, v]) => !filter || `${k} ${v}`.toLowerCase().includes(filter.toLowerCase()));
  if (Object.keys(asset.embedded).length === 0) return <p className="muted small">{d('detail.embeddedNone')}</p>;
  return (
    <>
      <input className="input" type="search" placeholder={d('detail.embeddedFilter')} aria-label={d('detail.embeddedFilter')} value={filter} onChange={(e) => setFilter(e.target.value)} />
      <dl className="dam-facts dam-embedded">
        {rows.map(([k, v]) => <div key={k} className="dam-fact"><dt>{k}</dt><dd>{v}</dd></div>)}
      </dl>
    </>
  );
}

export function Renditions({ asset }: { asset: AssetDetail }) {
  const d = useDamText();
  if (!asset.thumbnails.length) return <p className="muted small">{d('detail.thumbsNone')}</p>;
  return (
    <ul className="dam-renditions">
      {asset.thumbnails.map((t) => (
        <li key={t.name}>
          <span className="dam-mini"><img src={t.url} alt="" loading="lazy" /></span>
          <span className="dam-rendition-name">
            <strong>{t.name}</strong>
            {(t.description || t.group) && <span className="muted small">{[t.group, t.description].filter(Boolean).join(' · ')}</span>}
          </span>
          <a className="icon-btn" href={t.url} download={`${t.name}-${asset.filename}`} aria-label={d('detail.thumbDownload', { name: t.name })} title={d('detail.thumbDownload', { name: t.name })}>
            <DamIcon name="download" />
          </a>
        </li>
      ))}
    </ul>
  );
}

export function Versions({ asset, toast }: { asset: AssetDetail; toast: Toast }) {
  const d = useDamText();
  const { date } = useI18n();
  const restore = useRestoreVersion(asset.id);
  const [confirm, setConfirm] = useState<number | null>(null);
  if (!asset.versions.length) return <p className="muted small">{d('detail.noVersions')}</p>;
  return (
    <ol className="dam-versions">
      {asset.versions.map((v, i) => (
        <li key={v.id} className={i === 0 ? 'is-current' : undefined}>
          <span className="dam-vdot" aria-hidden><DamIcon name="history" size={14} /></span>
          <span className="dam-vmain">
            <strong>{date(iso(v.date), true)}</strong>
            <span className="muted small">
              {v.user && d('detail.versionBy', { name: v.user })}
              {v.note && <> · {v.note}</>}
            </span>
          </span>
          {i === 0 ? <span className="tag tag-xs">{d('detail.current')}</span> : asset.permissions.edit && (
            confirm === v.id ? (
              <span className="dam-vconfirm" role="alertdialog" aria-label={d('detail.restore')}>
                <span className="small">{d('detail.restoreBody', { date: date(iso(v.date), true) })}</span>
                <span className="inline">
                  <button type="button" className="btn btn-sm" onClick={() => setConfirm(null)}>{d('common.cancel')}</button>
                  <button type="button" className="btn btn-sm btn-primary" disabled={restore.isPending}
                    onClick={() => restore.mutate(v.id, { onSuccess: () => { setConfirm(null); toast.show(d('detail.restored')); }, onError: (e) => toast.show(e.message, true) })}>
                    {d('detail.restore')}
                  </button>
                </span>
              </span>
            ) : <button type="button" className="btn btn-sm" onClick={() => setConfirm(v.id)}>{d('detail.restore')}</button>
          )}
        </li>
      ))}
    </ol>
  );
}
