import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { ErrorState } from '../components/States';
import { useI18n } from '../i18n';
import { useToast } from '../access/ui';
import { bootstrap } from '../bootstrap';
import { downloadUrl, useAssetDetail, useAssetPages, useBulk, useFolderActions, useFolders, useUploadsDone, useZip } from './api';
import { StorageMark } from './AssetDrawer';
import { FacetPanel, FILTER_KEYS } from './FacetPanel';
import { MetaInput, metaLabel, TagEditor } from './controls';
import { UploadList } from './UploadList';
import { useUploadQueue } from './useUploadQueue';
import { FolderTree } from './FolderTree';
import { fileSize, iso, rangeSelect } from './format';
import { DamIcon, typeIcon } from './icons';
import { useDamText, type DamKey } from './text';
import type { AssetFolder, AssetTile, ListParams, MetadataInput, MetaValue, Tag } from './types';
import './dam.css';

/** The asset library: folders on the left, a filterable grid or list of files on the right. */
export function AssetsPage() {
  const d = useDamText();
  const { date } = useI18n();
  const toast = useToast();
  const zip = useZip();
  const [params, setParams] = useSearchParams();
  const folder = Number(params.get('folder') ?? 1) || 1;
  const view = params.get('view') === 'list' ? 'list' : 'grid';
  const navigate = useNavigate();
  // old links to the side sheet open the detail page
  const openId = params.get('asset') ? Number(params.get('asset')) : null;
  useEffect(() => {
    if (openId) navigate(`/assets/${openId}`, { replace: true });
  }, [openId, navigate]);
  const [q, setQ] = useState(params.get('q') ?? '');
  const list: ListParams = {
    folder,
    q: params.get('q') ?? '',
    type: params.get('type') ?? '',
    sort: (['name', 'date', 'type'].includes(params.get('sort') ?? '') ? params.get('sort') : 'name') as ListParams['sort'],
    desc: params.get('desc') === '1',
    ext: params.get('ext') ?? '',
    tag: params.get('tag') ?? '',
    usage: params.get('usage') ?? '',
    missing: params.get('missing') ?? '',
    status: params.get('status') ?? '',
  };
  const pages = useAssetPages(list);
  const assets = useMemo(() => pages.data?.pages.flatMap((p) => p.assets) ?? [], [pages.data]);
  const head = pages.data?.pages[0];
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [anchor, setAnchor] = useState<number | null>(null);
  const [dragOver, setDragOver] = useState(false);
  const [dialog, setDialog] = useState<
    | { kind: 'newFolder'; parent: { id: number; name: string } }
    | { kind: 'rename'; folder: AssetFolder }
    | { kind: 'deleteFolder'; folder: AssetFolder }
    | { kind: 'move'; ids: number[] }
    | { kind: 'delete'; ids: number[] }
    | { kind: 'tags'; ids: number[] }
    | { kind: 'metadata'; ids: number[] }
    | null
  >(null);
  const fileInput = useRef<HTMLInputElement>(null);
  const uploadsDone = useUploadsDone();
  const bulk = useBulk();

  const set = (patch: Record<string, string | null>) => {
    const next = new URLSearchParams(params);
    Object.entries(patch).forEach(([k, v]) => (v === null || v === '' ? next.delete(k) : next.set(k, v)));
    setParams(next, { replace: true });
  };

  // search as you type, a moment after the last key
  useEffect(() => {
    const t = window.setTimeout(() => q !== list.q && set({ q }), 250);
    return () => window.clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q]);
  useEffect(() => setSelected(new Set()), [folder, list.q, list.type, list.ext, list.tag, list.usage, list.missing, list.status]);
  // a stale link to a folder that is gone: back to all assets, with a notice
  const folderGone = folder !== 1 && pages.error instanceof ApiError && (pages.error.status === 404 || pages.error.status === 403);
  useEffect(() => {
    if (!folderGone) return;
    toast.show(d('folderGone'), true);
    set({ folder: null, asset: null });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [folderGone]);

  const queue = useUploadQueue({
    maxMb: head?.maxUploadMb ?? 0,
    tooLarge: (mb) => d('tooLarge', { mb }),
    onSettled: (done, total) => {
      uploadsDone();
      toast.show(d('uploaded', { n: done }), done < total);
    },
  });
  const upload = (files: File[]) => {
    if (!files.length) return;
    if (head && !head.canUpload) return toast.show(d('noUpload'), true);
    queue.add(files, folder);
  };

  const pick = (a: AssetTile, e: { shiftKey: boolean }) => {
    setSelected(e.shiftKey ? rangeSelect(assets.map((x) => x.id), selected, anchor, a.id) : rangeSelect([], selected, null, a.id));
    setAnchor(a.id);
  };
  const moveAssets = (folderId: number, ids: number[]) =>
    bulk.mutate({ action: 'move', ids, folderId }, {
      onSuccess: (r) => { toast.show(d('bulkDone', { done: r.done, failed: r.failed.length }), r.failed.length > 0); setSelected(new Set()); },
      onError: (e) => toast.show(e.message, true),
    });
  const dragData = (a: AssetTile) => JSON.stringify(selected.has(a.id) ? [...selected] : [a.id]);

  const remaining = (head?.total ?? 0) - assets.length;
  const filtered = !!list.q || FILTER_KEYS.some((k) => !!params.get(k));
  const clearAll = () => set({ q: null, ...Object.fromEntries(FILTER_KEYS.map((k) => [k, null])) });
  const folderName = head?.folder.crumbs[head.folder.crumbs.length - 1]?.name || d('all');
  const allOnPage = assets.length > 0 && assets.every((a) => selected.has(a.id));

  return (
    <div className="page dam-page">
      <div className="page-head">
        <div>
          <h1>{d('title')}</h1>
          <p className="muted">{d('subtitle')}</p>
        </div>
        <div className="head-actions">
          <Link className="btn" to="/assets/fields"><DamIcon name="tag" /> {d('fields.title')}</Link>
          <Link className="btn btn-primary" to={`/assets/upload?folder=${folder}`} aria-disabled={head ? !head.canUpload : undefined}>
            <DamIcon name="upload" /> {d('upload')}
          </Link>
          <input ref={fileInput} type="file" multiple hidden aria-hidden tabIndex={-1}
            onChange={(e) => { upload([...(e.target.files ?? [])]); e.target.value = ''; }} />
        </div>
      </div>

      <div className="dam-body">
        <aside className="dam-side" aria-label={d('refine')}>
          <FolderTree current={folder}
            onOpen={(f) => set({ folder: f.id === 1 ? null : String(f.id), asset: null })}
            onNew={(parent) => setDialog({ kind: 'newFolder', parent })}
            onRename={(f) => setDialog({ kind: 'rename', folder: f })}
            onDelete={(f) => setDialog({ kind: 'deleteFolder', folder: f })}
            onDropAssets={moveAssets} />
          <section className="panel dam-facets">
            <h2 className="dam-side-h">{d('searchWithin')}</h2>
            <label className="dam-search">
              <span className="sr-only">{d('search')}</span>
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" aria-hidden><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
              <input className="input" type="search" placeholder={d('search')} value={q} onChange={(e) => setQ(e.target.value)} />
            </label>
            {head?.facets && <FacetPanel facets={head.facets} params={params} onSet={set} />}
          </section>
        </aside>

        {/* the whole list is the drop zone; sorting and view sit on top of it */}
        <section className={`dam-main${dragOver ? ' is-over' : ''}`} aria-label={d('title')}
          onDragOver={(e) => { if (e.dataTransfer.types.includes('Files') && head?.canUpload !== false) { e.preventDefault(); setDragOver(true); } }}
          onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node)) setDragOver(false); }}
          onDrop={(e) => { if (!e.dataTransfer.files.length) return; e.preventDefault(); setDragOver(false); upload([...e.dataTransfer.files]); }}>
          <div className="dam-bar">
            <label className="dam-selectall">
              <input type="checkbox" checked={allOnPage} disabled={!assets.length}
                onChange={(e) => setSelected(e.target.checked ? new Set(assets.map((a) => a.id)) : new Set())} />
              {d('selectAll')}
            </label>
            <strong className="dam-bar-folder">{folderName}</strong>
            {head && <span className="dam-range">{head.total ? d('range', { from: 1, to: assets.length, total: head.total }) : d('range0')}</span>}
            {filtered && <button type="button" className="link-btn dam-clear" onClick={clearAll}>{d('clearAll')}</button>}
            <span className="grow" />
            <select className="input dam-sort" aria-label={d('sort')} value={`${list.sort}${list.desc ? '-desc' : ''}`}
              onChange={(e) => { const [s, desc] = e.target.value.split('-'); set({ sort: s === 'name' ? null : s, desc: desc ? '1' : null }); }}>
              <option value="name">{d('sort.name')} A–Z</option>
              <option value="name-desc">{d('sort.name')} Z–A</option>
              <option value="date-desc">{d('sort.date')}</option>
              <option value="type">{d('sort.type')}</option>
            </select>
            <div className="dam-views" role="group" aria-label={d('grid') + ' / ' + d('list')}>
              <button type="button" className={view === 'grid' ? 'is-on' : ''} aria-pressed={view === 'grid'} aria-label={d('grid')} title={d('grid')} onClick={() => set({ view: null })}><DamIcon name="grid" /></button>
              <button type="button" className={view === 'list' ? 'is-on' : ''} aria-pressed={view === 'list'} aria-label={d('list')} title={d('list')} onClick={() => set({ view: 'list' })}><DamIcon name="list" /></button>
            </div>
          </div>

          {selected.size > 0 && (
            <div className="dam-bulk" role="region" aria-label={d('selected', { n: selected.size })}>
              <strong>{d('selected', { n: selected.size })}</strong>
              <button type="button" className="btn btn-sm" disabled={zip.isPending}
                onClick={() => zip.mutate([...selected], { onSuccess: () => toast.show(d('zipStarted')), onError: (e) => toast.show(e.message, true) })}>
                <DamIcon name="zip" /> {d('downloadZip')}
              </button>
              <button type="button" className="btn btn-sm" onClick={() => setDialog({ kind: 'tags', ids: [...selected] })}><DamIcon name="tag" /> {d('addTags')}</button>
              <button type="button" className="btn btn-sm" onClick={() => setDialog({ kind: 'metadata', ids: [...selected] })}>{d('editMetadata')}</button>
              <button type="button" className="btn btn-sm" onClick={() => setDialog({ kind: 'move', ids: [...selected] })}>{d('moveTo')}</button>
              <button type="button" className="btn btn-sm btn-danger" onClick={() => setDialog({ kind: 'delete', ids: [...selected] })}>{d('delete')}</button>
              <span className="grow" />
              <button type="button" className="btn btn-sm" onClick={() => setSelected(new Set(assets.map((a) => a.id)))}>{d('selectAll')}</button>
              <button type="button" className="btn btn-sm" onClick={() => setSelected(new Set())}>{d('clear')}</button>
            </div>
          )}

          <UploadList queue={queue} />
          {dragOver && <div className="dam-drop-over" aria-hidden><DamIcon name="cloud" size={22} /> {d('dropHere', { folder: head?.folder.path ?? '/' })}</div>}
          {pages.isError && <ErrorState message={pages.error.message} onRetry={() => pages.refetch()} />}
          {pages.isLoading && <p className="state">{d('common.loading')}</p>}
          {pages.isSuccess && assets.length === 0 && (
            <div className="dam-empty">
              <span className="dam-empty-icon"><DamIcon name="image" size={22} /></span>
              <p>{filtered ? d('emptySearch') : d('empty')}</p>
            </div>
          )}

          {view === 'grid' ? (
            <ul className="dam-grid">
              {assets.map((a) => (
                <li key={a.id} className={`dam-card${selected.has(a.id) ? ' is-selected' : ''}`} draggable
                  onDragStart={(e) => { e.dataTransfer.setData('application/x-catlyn-assets', dragData(a)); e.dataTransfer.effectAllowed = 'move'; }}>
                  <input type="checkbox" className="dam-check" aria-label={d('select', { name: a.filename })} checked={selected.has(a.id)}
                    onChange={() => undefined} onClick={(e) => pick(a, e)} />
                  {a.expired && <span className="dam-badge dam-badge-expired">{d('status.expired')}</span>}
                  <Link to={`/assets/${a.id}`} className="dam-thumb" aria-label={a.filename}>
                    {a.thumbnail ? <img src={a.thumbnail} alt="" loading="lazy" /> : <span className="dam-fileicon"><DamIcon name={typeIcon(a.type)} size={30} /></span>}
                  </Link>
                  <div className="dam-card-body">
                    <Link to={`/assets/${a.id}`} className="dam-name" title={a.filename}>{a.filename}</Link>
                    <div className="dam-card-btns">
                      <a className="btn btn-sm btn-primary" href={downloadUrl(a.id)} download aria-label={d('download', { name: a.filename })}><DamIcon name="download" size={15} /> {d('detail.download')}</a>
                      <Link className="btn btn-sm" to={`/assets/${a.id}?tab=share`}><DamIcon name="link" size={15} /> {d('share')}</Link>
                    </div>
                    <span className="dam-meta">
                      <span>{(a.extension || 'file').toUpperCase()}</span>
                      <span>{fileSize(a.size)}</span>
                      {a.width && a.height ? <span>{a.width} × {a.height}</span> : null}
                      <span className="grow" />
                      {head && <StorageMark kind={head.storage} size={15} />}
                    </span>
                  </div>
                  <div className="dam-card-foot">
                    <Link to={`/assets/${a.id}`}><DamIcon name="image" size={15} /> {d('details')}</Link>
                    <Link to={`/assets/${a.id}?edit=1`}><DamIcon name="tag" size={15} /> {d('edit')}</Link>
                    <span className="dam-date">{date(iso(a.modificationDate))}</span>
                  </div>
                </li>
              ))}
            </ul>
          ) : assets.length > 0 && (
            <table className="dam-table">
              <thead>
                <tr>
                  <th scope="col" className="dam-col-check">
                    <input type="checkbox" aria-label={d('selectAll')} checked={assets.length > 0 && assets.every((a) => selected.has(a.id))}
                      onChange={(e) => setSelected(e.target.checked ? new Set(assets.map((a) => a.id)) : new Set())} />
                  </th>
                  <th scope="col">{d('col.name')}</th>
                  <th scope="col">{d('col.type')}</th>
                  <th scope="col" className="num">{d('col.size')}</th>
                  <th scope="col">{d('col.changed')}</th>
                  <th scope="col"><span className="sr-only">{d('detail.download')}</span></th>
                </tr>
              </thead>
              <tbody>
                {assets.map((a) => (
                  <tr key={a.id} className={selected.has(a.id) ? 'is-selected' : undefined} draggable
                    onDragStart={(e) => e.dataTransfer.setData('application/x-catlyn-assets', dragData(a))}>
                    <td className="dam-col-check">
                      <input type="checkbox" aria-label={d('select', { name: a.filename })} checked={selected.has(a.id)} onChange={() => undefined} onClick={(e) => pick(a, e)} />
                    </td>
                    <td>
                      <Link className="dam-rowname" to={`/assets/${a.id}`}>
                        <span className="dam-mini">{a.thumbnail ? <img src={a.thumbnail} alt="" loading="lazy" /> : <DamIcon name={typeIcon(a.type)} />}</span>
                        {a.filename}
                        {a.expired && <span className="dam-badge dam-badge-expired">{d('status.expired')}</span>}
                      </Link>
                    </td>
                    <td>{d(`type.${a.type}` as DamKey)}</td>
                    <td className="num">{fileSize(a.size)}</td>
                    <td>{date(iso(a.modificationDate), true)}</td>
                    <td><a className="icon-btn" href={downloadUrl(a.id)} download aria-label={d('download', { name: a.filename })}><DamIcon name="download" /></a></td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {remaining > 0 && (
            <div className="dam-more">
              <button type="button" className="btn" disabled={pages.isFetchingNextPage} onClick={() => pages.fetchNextPage()}>{d('more', { n: remaining })}</button>
            </div>
          )}
        </section>
      </div>

      {dialog?.kind === 'newFolder' && <FolderNameDialog title={dialog.parent.name ? d('newFolderIn', { name: dialog.parent.name }) : d('newFolder')} action={d('createFolder')} parentId={dialog.parent.id} onClose={() => setDialog(null)} onDone={(f) => { setDialog(null); set({ folder: String(f.id) }); }} />}
      {dialog?.kind === 'rename' && <FolderNameDialog title={d('renameFolder')} action={d('renameFolder')} folder={dialog.folder} onClose={() => setDialog(null)} onDone={() => setDialog(null)} />}
      {dialog?.kind === 'deleteFolder' && <DeleteFolderDialog folder={dialog.folder} onClose={() => setDialog(null)} onDone={() => { setDialog(null); if (folder === dialog.folder.id) set({ folder: null }); }} />}
      {dialog?.kind === 'move' && <MoveDialog n={dialog.ids.length} busy={bulk.isPending} onClose={() => setDialog(null)} onMove={(target) => { moveAssets(target, dialog.ids); setDialog(null); }} />}
      {dialog?.kind === 'delete' && (
        <DeleteAssetsDialog n={dialog.ids.length} busy={bulk.isPending} onClose={() => setDialog(null)}
          onDelete={(force) => bulk.mutate({ action: 'delete', ids: dialog.ids, force }, {
            onSuccess: (r) => { setDialog(null); setSelected(new Set()); toast.show(d('bulkDone', { done: r.done, failed: r.failed.length }), r.failed.length > 0); },
            onError: (e) => toast.show(e.message, true),
          })} />
      )}
      {dialog?.kind === 'tags' && (
        <BulkTagsDialog n={dialog.ids.length} busy={bulk.isPending} onClose={() => setDialog(null)}
          onApply={(tags) => bulk.mutate({ action: 'tag', ids: dialog.ids, tagIds: tags.map((t) => t.id) }, {
            onSuccess: (r) => { setDialog(null); toast.show(d('bulkDone', { done: r.done, failed: r.failed.length }), r.failed.length > 0); },
            onError: (e) => toast.show(e.message, true),
          })} />
      )}
      {dialog?.kind === 'metadata' && (
        <BulkMetaDialog ids={dialog.ids} busy={bulk.isPending} error={bulk.error} onClose={() => { bulk.reset(); setDialog(null); }}
          onApply={(metadata) => bulk.mutate({ action: 'metadata', ids: dialog.ids, metadata }, {
            onSuccess: (r) => { setDialog(null); toast.show(d('bulkDone', { done: r.done, failed: r.failed.length }), r.failed.length > 0); },
          })} />
      )}
      {toast.node}
    </div>
  );
}

function Shell({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <Dialog.Portal>
      <Dialog.Overlay className="overlay" />
      <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
        <Dialog.Title className="dialog-title">{title}</Dialog.Title>
        {children}
      </Dialog.Content>
    </Dialog.Portal>
  );
}

const fieldError = (e: unknown) => (e instanceof ApiError ? (e.body as { errors?: Record<string, string> } | undefined)?.errors : undefined);

function FolderNameDialog({ title, action, parentId, folder, onClose, onDone }: {
  title: string; action: string; parentId?: number; folder?: AssetFolder; onClose: () => void; onDone: (f: { id: number }) => void;
}) {
  const d = useDamText();
  const { create, update } = useFolderActions();
  const [name, setName] = useState(folder?.name ?? '');
  const m = folder ? update : create;
  const errors = fieldError(m.error);
  const submit = () => (folder
    ? update.mutate({ id: folder.id, name }, { onSuccess: (f) => onDone(f) })
    : create.mutate({ parentId: parentId ?? 1, name }, { onSuccess: (f) => onDone(f) }));
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Shell title={title}>
        <form className="stack" onSubmit={(e) => { e.preventDefault(); submit(); }}>
          <label className="field">
            <span>{d('folderName')}</span>
            <input className="input" autoFocus value={name} aria-invalid={!!errors?.name} onChange={(e) => setName(e.target.value)} />
            {errors?.name && <span className="form-error">{errors.name}</span>}
          </label>
          {m.error && !errors && <p className="form-error" role="alert">{m.error.message}</p>}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
            <button type="submit" className="btn btn-primary" disabled={!name.trim() || m.isPending}>{action}</button>
          </div>
        </form>
      </Shell>
    </Dialog.Root>
  );
}

function DeleteFolderDialog({ folder, onClose, onDone }: { folder: AssetFolder; onClose: () => void; onDone: () => void }) {
  const d = useDamText();
  const { remove } = useFolderActions();
  const [typed, setTyped] = useState('');
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Shell title={d('deleteFolder')}>
        <p>{d('deleteFolderBody', { name: folder.name })}</p>
        <label className="field">
          <span>{d('folderName')}</span>
          <input className="input" autoFocus value={typed} onChange={(e) => setTyped(e.target.value)} />
        </label>
        {remove.error && <p className="form-error" role="alert">{remove.error.message}</p>}
        <div className="dialog-actions">
          <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
          <button type="button" className="btn btn-danger" disabled={typed !== folder.name || remove.isPending}
            onClick={() => remove.mutate({ id: folder.id, confirm: typed }, { onSuccess: onDone })}>{d('deleteFolder')}</button>
        </div>
      </Shell>
    </Dialog.Root>
  );
}

function MoveDialog({ n, busy, onClose, onMove }: { n: number; busy: boolean; onClose: () => void; onMove: (folder: number) => void }) {
  const d = useDamText();
  const [target, setTarget] = useState<number | null>(null);
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Shell title={d('moveTitle', { n })}>
        <fieldset className="dam-pick">
          <legend>{d('moveTarget')}</legend>
          <label className="check"><input type="radio" name="dam-target" checked={target === 1} onChange={() => setTarget(1)} /> /</label>
          <PickBranch parent={1} depth={1} value={target} onPick={setTarget} />
        </fieldset>
        <div className="dialog-actions">
          <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
          <button type="button" className="btn btn-primary" disabled={target === null || busy} onClick={() => target !== null && onMove(target)}>{d('move')}</button>
        </div>
      </Shell>
    </Dialog.Root>
  );
}

function PickBranch({ parent, depth, value, onPick }: { parent: number; depth: number; value: number | null; onPick: (id: number) => void }) {
  const folders = useFolders(parent);
  const [open, setOpen] = useState<Set<number>>(new Set());
  return (
    <>
      {(folders.data ?? []).map((f) => (
        <div key={f.id}>
          <div className="dam-pick-row" style={{ paddingLeft: depth * 16 }}>
            {f.hasChildren
              ? <button type="button" className="dam-twist" aria-label={`${f.name}`} aria-expanded={open.has(f.id)} onClick={() => setOpen((s) => { const x = new Set(s); if (x.has(f.id)) x.delete(f.id); else x.add(f.id); return x; })}>{open.has(f.id) ? '▾' : '▸'}</button>
              : <span className="dam-twist" />}
            <label className="check"><input type="radio" name="dam-target" checked={value === f.id} onChange={() => onPick(f.id)} /> {f.name}</label>
          </div>
          {open.has(f.id) && <PickBranch parent={f.id} depth={depth + 1} value={value} onPick={onPick} />}
        </div>
      ))}
    </>
  );
}

function DeleteAssetsDialog({ n, busy, onClose, onDelete }: { n: number; busy: boolean; onClose: () => void; onDelete: (force: boolean) => void }) {
  const d = useDamText();
  const [force, setForce] = useState(false);
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Shell title={d('deleteTitle', { n })}>
        <p>{d('deleteBody')}</p>
        <label className="check"><input type="checkbox" checked={force} onChange={(e) => setForce(e.target.checked)} /> {d('deleteForce')}</label>
        <div className="dialog-actions">
          <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
          <button type="button" className="btn btn-danger" disabled={busy} onClick={() => onDelete(force)}>{d('delete')}</button>
        </div>
      </Shell>
    </Dialog.Root>
  );
}

function BulkTagsDialog({ n, busy, onClose, onApply }: { n: number; busy: boolean; onClose: () => void; onApply: (tags: Tag[]) => void }) {
  const d = useDamText();
  const [tags, setTags] = useState<Tag[]>([]);
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Shell title={d('tagsTitle', { n })}>
        <div className="stack">
          <TagEditor label={d('detail.tags')} value={tags} onChange={setTags} />
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
            <button type="button" className="btn btn-primary" disabled={!tags.length || busy} onClick={() => onApply(tags)}>{d('apply')}</button>
          </div>
        </div>
      </Shell>
    </Dialog.Root>
  );
}

/** The fields come from the first selected asset: the predefined ones are the same for all. */
function BulkMetaDialog({ ids, busy, error, onClose, onApply }: { ids: number[]; busy: boolean; error: Error | null; onClose: () => void; onApply: (m: MetadataInput) => void }) {
  const d = useDamText();
  const first = useAssetDetail(ids[0]);
  const [lang, setLang] = useState('');
  const [values, setValues] = useState<Record<string, MetaValue>>({});
  const fields = (first.data?.metadata ?? []).filter((f) => f.editable);
  const known: Record<string, string> = { title: d('detail.meta.title'), alt: d('detail.meta.alt'), copyright: d('detail.meta.copyright') };
  const filled = Object.entries(values).filter(([, v]) => v !== '' && v !== null && v !== false);
  const errors = error instanceof ApiError ? (error.body as { errors?: Record<string, string> } | undefined)?.errors : undefined;
  const submit = () => {
    const out: MetadataInput = {};
    filled.forEach(([name, v]) => {
      const f = fields.find((x) => x.name === name);
      out[name] = { [f?.localized ? lang : '']: v };
    });
    onApply(out);
  };
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Shell title={d('metaTitle', { n: ids.length })}>
        <div className="stack">
        <p className="muted small">{d('metaBody')}</p>
        <label className="field">
          <span>{d('metaLanguage')}</span>
          <select className="input" value={lang} onChange={(e) => setLang(e.target.value)}>
            <option value="">{d('allLanguages')}</option>
            {(bootstrap.locales ?? []).map((l) => <option key={l} value={l}>{l.toUpperCase()}</option>)}
          </select>
        </label>
        {first.isLoading && <p className="state">{d('common.loading')}</p>}
        {fields.map((f) => (
          <div key={f.name} className={`field${f.type === 'checkbox' ? ' field-check' : ''}`}>
            <label htmlFor={`dam-bulk-${f.name}`}>{metaLabel(f.name, known)}{!f.localized && <> <span className="tag tag-xs">{d('allLanguages')}</span></>}</label>
            <MetaInput id={`dam-bulk-${f.name}`} field={f} value={values[f.name]} onChange={(v) => setValues((x) => ({ ...x, [f.name]: v }))} />
            {errors?.[`metadata.${f.name}`] && <span className="form-error">{errors[`metadata.${f.name}`]}</span>}
          </div>
        ))}
        {error && !errors && <p className="form-error" role="alert">{error.message}</p>}
        <div className="dialog-actions">
          <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
          <button type="button" className="btn btn-primary" disabled={!filled.length || busy} onClick={submit}>{d('apply')}</button>
        </div>
        </div>
      </Shell>
    </Dialog.Root>
  );
}
