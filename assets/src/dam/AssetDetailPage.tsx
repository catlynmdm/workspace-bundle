import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { ApiError } from '../api/client';
import { ErrorState } from '../components/States';
import { useI18n } from '../i18n';
import { useToast } from '../access/ui';
import { useAssetDetail, useShareActions, useShareLinks } from './api';
import { Actions, EmbeddedList, MetadataTab, Overview, Preview, Renditions, StorageMark, Versions } from './AssetDrawer';
import { metaLabel } from './controls';
import { fileSize } from './format';
import { DamIcon, typeIcon } from './icons';
import { useDamText, type DamKey } from './text';
import type { AssetDetail, MetaField } from './types';
import './dam.css';

type Tab = 'details' | 'embedded' | 'renditions' | 'history' | 'usage' | 'share';
const TABS: Tab[] = ['details', 'embedded', 'renditions', 'history', 'usage', 'share'];

/** One asset on its own page: the file on the left, what is known about it on the right. */
export function AssetDetailPage() {
  const d = useDamText();
  const toast = useToast();
  const navigate = useNavigate();
  const id = Number(useParams().id);
  const detail = useAssetDetail(Number.isFinite(id) ? id : null);
  const gone = detail.error instanceof ApiError && (detail.error.status === 404 || detail.error.status === 403);
  useEffect(() => {
    if (!gone) return;
    toast.show(d('assetGone'), true);
    navigate('/assets', { replace: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [gone]);

  return (
    <div className="page dam-detail">
      {detail.isLoading && <div className="skeleton-row" style={{ height: 420 }} />}
      {detail.isError && !gone && <ErrorState message={detail.error.message} onRetry={() => detail.refetch()} />}
      {detail.data && <Body key={detail.data.id} asset={detail.data} toast={toast} onGone={() => navigate(`/assets?folder=${detail.data!.parentId}`)} />}
      {toast.node}
    </div>
  );
}

function Body({ asset, toast, onGone }: { asset: AssetDetail; toast: ReturnType<typeof useToast>; onGone: () => void }) {
  const d = useDamText();
  const [params, setParams] = useSearchParams();
  const asked = params.get('tab') as Tab | null;
  const [tab, setTab] = useState<Tab>(asked && TABS.includes(asked) ? asked : 'details');
  const editing = params.get('edit') === '1';
  const setEditing = (on: boolean) => {
    const next = new URLSearchParams(params);
    if (on) next.set('edit', '1');
    else next.delete('edit');
    setParams(next, { replace: true });
  };
  const folders = asset.folder.split('/').filter(Boolean);
  const tabs: { id: Tab; label: string; n?: number }[] = [
    { id: 'details', label: d('detail.tab.details') },
    { id: 'embedded', label: d('detail.tab.embedded'), n: Object.keys(asset.embedded).length },
    ...(asset.type === 'image' ? [{ id: 'renditions' as Tab, label: d('detail.tab.renditions'), n: asset.thumbnails.length }] : []),
    { id: 'history', label: d('detail.tab.history'), n: asset.versions.length },
    { id: 'usage', label: d('detail.tab.usage'), n: asset.usage.total },
    { id: 'share', label: d('detail.tab.share') },
  ];

  return (
    <>
      <nav className="dam-crumbs" aria-label={d('folders')}>
        <Link to="/assets">{d('all')}</Link>
        {folders.map((f, i) => (
          <span key={i}>
            <span className="dam-crumb-sep" aria-hidden>›</span>
            {i === folders.length - 1 ? <Link to={`/assets?folder=${asset.parentId}`}>{f}</Link> : <span>{f}</span>}
          </span>
        ))}
        <span className="dam-crumb-sep" aria-hidden>›</span>
        <span className="dam-crumb-here">{asset.filename}</span>
      </nav>

      <div className="dam-detail-grid">
        <section className="panel dam-detail-media">
          <header className="dam-detail-title">
            <span className="dam-drawer-icon"><DamIcon name={typeIcon(asset.type)} /></span>
            <h1 title={asset.filename}>{asset.filename}</h1>
            {asset.status?.expired && <span className="dam-badge dam-badge-expired">{d('status.expired')}</span>}
            <StorageMark kind={asset.storage} />
          </header>
          <Preview asset={asset} />
          <Actions asset={asset} toast={toast} onClose={onGone} />
          <dl className="dam-strip">
            <div><dt>{d('col.type')}</dt><dd>{d(`type.${asset.type}` as DamKey)}</dd></div>
            <div><dt>{d('facet.format')}</dt><dd>{(asset.extension || '—').toUpperCase()}</dd></div>
            <div><dt>{d('detail.size')}</dt><dd>{fileSize(asset.size)}</dd></div>
            {asset.dimensions && <div><dt>{d('detail.dimensions')}</dt><dd>{asset.dimensions.width} × {asset.dimensions.height}</dd></div>}
          </dl>
        </section>

        <section className="panel dam-detail-info">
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
            {tab === 'details' && (
              <>
                <Completeness asset={asset} />
                {asset.status && <RightsLine asset={asset} />}
                {editing ? (
                  <MetadataTab asset={asset} toast={toast} embeddedList={false} onDone={() => setEditing(false)} />
                ) : (
                  <MetaRead asset={asset} onEdit={asset.permissions.edit ? () => setEditing(true) : undefined} />
                )}
                <Overview asset={asset} toast={toast} onClose={onGone} parts={['name', 'tags', 'info']} />
              </>
            )}
            {tab === 'embedded' && <EmbeddedList asset={asset} />}
            {tab === 'renditions' && <Renditions asset={asset} />}
            {tab === 'history' && <Versions asset={asset} toast={toast} />}
            {tab === 'share' && <SharePanel asset={asset} toast={toast} />}
            {tab === 'usage' && <Overview asset={asset} toast={toast} onClose={() => undefined} parts={['usage']} />}
          </div>
        </section>
      </div>
    </>
  );
}

function Completeness({ asset }: { asset: AssetDetail }) {
  const d = useDamText();
  const c = asset.completeness;
  if (!c || !c.total) return null;
  const percent = Math.floor((c.filled / c.total) * 100);
  const tone = c.requiredFilled < c.required ? 'low' : percent >= 80 ? 'high' : 'mid';
  return (
    <div className={`dam-complete tone-${tone}`}>
      <div className="dam-complete-top">
        <strong>{d('detail.metadata')}</strong>
        <span className="dam-complete-bar" aria-hidden><span style={{ width: `${percent}%` }} /></span>
        <span>{d('detail.completeness', { percent, filled: c.filled, total: c.total })}</span>
      </div>
      {c.required > 0 && <span className="muted small">{d('detail.requiredDone', { filled: c.requiredFilled, total: c.required })}</span>}
    </div>
  );
}

function RightsLine({ asset }: { asset: AssetDetail }) {
  const d = useDamText();
  const { date } = useI18n();
  const s = asset.status!;
  if (!s.expires) return null;
  const when = date(`${s.expires}T00:00:00`);
  return (
    <p className={`dam-rights${s.expired ? ' is-expired' : ''}`}>
      <DamIcon name="history" size={15} /> {s.expired ? d('detail.expiredOn', { date: when }) : d('detail.expires', { date: when })}
    </p>
  );
}

/** Values to read, Required first in each group; "Edit all" switches to the form. */
function MetaRead({ asset, onEdit }: { asset: AssetDetail; onEdit?: () => void }) {
  const d = useDamText();
  const { uiLocale, date } = useI18n();
  const known: Record<string, string> = { title: d('detail.meta.title'), alt: d('detail.meta.alt'), copyright: d('detail.meta.copyright') };
  const groups = useMemo(() => {
    const map = new Map<string, MetaField[]>();
    asset.metadata.forEach((f) => map.set(f.group ?? '', [...(map.get(f.group ?? '') ?? []), f]));
    return [...map.entries()]
      .sort(([a], [b]) => a.localeCompare(b))
      .map(([g, fields]) => [g, [...fields].sort((x, y) => Number(!!y.required) - Number(!!x.required) || x.name.localeCompare(y.name))] as const);
  }, [asset.metadata]);
  const show = (f: MetaField): string | null => {
    const v = f.values[uiLocale] ?? f.values.en ?? f.values[''] ?? Object.values(f.values)[0];
    if (v === null || v === undefined || v === '') return null;
    if (typeof v === 'boolean') return v ? '✓' : null;
    if (f.type === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(v)) return date(`${v}T00:00:00`);
    return v;
  };
  return (
    <section className="dam-sec dam-read">
      <div className="inline">
        {onEdit && <button type="button" className="btn btn-sm btn-primary" onClick={onEdit}><DamIcon name="tag" size={15} /> {d('detail.editAll')}</button>}
      </div>
      {asset.metadata.length === 0 && <p className="muted small">{d('detail.noFields')}</p>}
      {groups.map(([group, fields]) => (
        <div key={group} className="dam-read-group">
          {groups.length > 1 && <h4>{group || d('detail.general')}</h4>}
          <dl>
            {fields.map((f) => {
              const value = show(f);
              return (
                <div key={f.name} className={`dam-read-row${!value && f.required ? ' is-missing' : ''}`}>
                  <dt>
                    {metaLabel(f.name, known)}
                    {f.required && <span className="dam-req">{d('required')}</span>}
                  </dt>
                  <dd>
                    {value ?? <span className="muted">{d('detail.notSet')}</span>}
                    {onEdit && f.editable && (
                      <button type="button" className="icon-btn dam-pencil" aria-label={`${d('detail.editAll')}: ${metaLabel(f.name, known)}`} onClick={onEdit}>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" aria-hidden><path d="M4 20h4L19 9l-4-4L4 16zM14 6l4 4" /></svg>
                      </button>
                    )}
                  </dd>
                </div>
              );
            })}
          </dl>
        </div>
      ))}
    </section>
  );
}

/** Public links: made with an expiry, copied, counted and deleted here. */
function SharePanel({ asset, toast }: { asset: AssetDetail; toast: ReturnType<typeof useToast> }) {
  const d = useDamText();
  const { date } = useI18n();
  const q = useShareLinks(asset.id);
  const { create, revoke } = useShareActions(asset.id);
  const [days, setDays] = useState<string>('30');
  const copy = (url: string, msg: DamKey = 'share.copied') => void navigator.clipboard?.writeText(url).then(() => toast.show(d(msg)), () => toast.show(url));
  const when = (t: number) => date(new Date(t * 1000).toISOString());
  const links = q.data?.links ?? [];
  return (
    <div className="dam-share stack">
      <div>
        <h3 className="dam-h">{d('share.title')}</h3>
        <p className="muted small">{d('share.hint')}</p>
      </div>
      {asset.permissions.edit ? (
        <div className="dam-share-new">
          <label className="field">
            <span>{d('share.expires')}</span>
            <select className="input" value={days} onChange={(e) => setDays(e.target.value)}>
              {(q.data?.expiry ?? [7, 30, null]).map((n) => (
                <option key={String(n)} value={n === null ? '' : String(n)}>{n === null ? d('share.never') : d('share.days', { n })}</option>
              ))}
            </select>
          </label>
          <button type="button" className="btn btn-primary" disabled={create.isPending}
            onClick={() => create.mutate(days === '' ? null : Number(days), { onSuccess: (l) => copy(l.url, 'share.made') })}>
            <DamIcon name="link" /> {d('share.create')}
          </button>
        </div>
      ) : <p className="dam-note">{d('share.noRight')}</p>}
      {create.error && <p className="form-error" role="alert">{create.error.message}</p>}
      {q.data && !links.length && <p className="muted">{d('share.none')}</p>}
      <ul className="dam-share-list">
        {links.map((l) => (
          <li key={l.id} className={l.expired ? 'is-expired' : ''}>
            <div className="dam-share-url">
              <input className="input mono" readOnly value={l.url} aria-label={d('share.title')} onFocus={(e) => e.target.select()} />
              <button type="button" className="btn btn-sm" disabled={l.expired} onClick={() => copy(l.url)}><DamIcon name="link" size={14} /> {d('share.copy')}</button>
              {asset.permissions.edit && (
                <button type="button" className="icon-btn" aria-label={d('share.revoke')} title={d('share.revoke')}
                  onClick={() => revoke.mutate(l.id, { onSuccess: () => toast.show(d('share.revoked')) })}>
                  <DamIcon name="x" size={14} />
                </button>
              )}
            </div>
            <div className="dam-share-meta small">
              {l.expired
                ? <span className="dam-badge-expired dam-badge">{d('share.expired')}</span>
                : <span>{l.expires ? d('share.until', { date: when(l.expires) }) : d('share.forever')}</span>}
              <span className="muted">{d('share.opened', { n: l.hits })}</span>
              <span className="muted">{d('share.by', { name: l.createdBy ?? '—', date: when(l.created) })}</span>
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}
