import { useEffect, useMemo, useRef, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useQueryClient } from '@tanstack/react-query';
import { useAssetPages } from './api';
import { FolderTree } from './FolderTree';
import { tileMeta } from './format';
import { DamIcon, typeIcon } from './icons';
import { useDamText, type DamKey } from './text';
import { UploadList } from './UploadList';
import { useUploadQueue } from './useUploadQueue';
import type { AssetTile, ListParams } from './types';
import './dam.css';

export type PickedAsset = AssetTile;

/**
 * The asset library in a dialog, for image, gallery and relation fields: browse folders,
 * search, upload into the open folder, pick one or several files.
 */
export function AssetPickerDialog({ open, onClose, onPick, multiple = false, types = [], exclude = [] }: {
  open: boolean;
  onClose: () => void;
  onPick: (assets: PickedAsset[]) => void;
  multiple?: boolean;
  /** asset types to offer, e.g. ['image']; empty means all */
  types?: string[];
  /** ids already chosen, shown as taken */
  exclude?: number[];
}) {
  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        {open && <PickerBody onClose={onClose} onPick={onPick} multiple={multiple} types={types} exclude={exclude} />}
      </Dialog.Portal>
    </Dialog.Root>
  );
}

function PickerBody({ onClose, onPick, multiple, types, exclude }: { onClose: () => void; onPick: (a: PickedAsset[]) => void; multiple: boolean; types: string[]; exclude: number[] }) {
  const d = useDamText();
  const qc = useQueryClient();
  const [folder, setFolder] = useState(1);
  const [q, setQ] = useState('');
  const [search, setSearch] = useState('');
  const [type, setType] = useState(types.length === 1 ? types[0] : '');
  const [sort, setSort] = useState<ListParams['sort']>('name');
  const [chosen, setChosen] = useState<Map<number, PickedAsset>>(new Map());
  const fileInput = useRef<HTMLInputElement>(null);
  useEffect(() => {
    const t = window.setTimeout(() => setSearch(q), 250);
    return () => window.clearTimeout(t);
  }, [q]);

  const pages = useAssetPages({ folder, q: search, type, sort, desc: sort === 'date' });
  const head = pages.data?.pages[0];
  const all = useMemo(() => pages.data?.pages.flatMap((p) => p.assets) ?? [], [pages.data]);
  // with several allowed types and none chosen, the list still offers only those
  const assets = types.length && !type ? all.filter((a) => types.includes(a.type)) : all;
  const remaining = (head?.total ?? 0) - all.length;
  const taken = new Set(exclude);

  const queue = useUploadQueue({
    maxMb: head?.maxUploadMb ?? 0,
    tooLarge: (mb) => d('tooLarge', { mb }),
    onSettled: () => {
      // newest first, so what was just uploaded is on top
      setSort('date');
      void qc.invalidateQueries({ queryKey: ['dam'] });
    },
  });

  const toggle = (a: PickedAsset) => {
    if (!multiple) return onPick([a]);
    setChosen((m) => {
      const next = new Map(m);
      if (next.has(a.id)) next.delete(a.id);
      else next.set(a.id, a);
      return next;
    });
  };
  const typeLabel = (t: string) => d(`type.${t}` as DamKey);

  return (
    <Dialog.Content className="dialog dam-picker" aria-describedby={undefined}>
      <div className="dam-picker-head">
        <Dialog.Title className="dialog-title">{multiple ? d('picker.titleMany') : d('picker.title')}</Dialog.Title>
        {types.length > 0 && <span className="tag tag-xs">{d('picker.only', { types: types.map(typeLabel).join(', ') })}</span>}
        <span className="grow" />
        <Dialog.Close className="icon-btn" aria-label={d('detail.close')}><DamIcon name="x" /></Dialog.Close>
      </div>
      <div className="dam-picker-body">
        <FolderTree current={folder} onOpen={(f) => setFolder(f.id)} />
        <div className="dam-picker-main">
          <div className="dam-toolbar">
            <label className="dam-search">
              <span className="sr-only">{d('search')}</span>
              <input className="input" type="search" autoFocus placeholder={d('search')} value={q} onChange={(e) => setQ(e.target.value)} />
            </label>
            {types.length !== 1 && (
              <select className="input dam-type" aria-label={d('anyType')} value={type} onChange={(e) => setType(e.target.value)}>
                <option value="">{d('anyType')}</option>
                {(types.length ? types : head?.types ?? []).map((t) => <option key={t} value={t}>{typeLabel(t)}</option>)}
              </select>
            )}
            <span className="grow" />
            <button type="button" className="btn btn-sm" disabled={head ? !head.canUpload : true} onClick={() => fileInput.current?.click()}>
              <DamIcon name="upload" /> {d('upload')}
            </button>
            <input ref={fileInput} type="file" multiple hidden aria-hidden tabIndex={-1} accept={types.length === 1 && types[0] === 'image' ? 'image/*' : undefined}
              onChange={(e) => { queue.add([...(e.target.files ?? [])], folder); e.target.value = ''; }} />
          </div>
          <UploadList queue={queue} />
          {pages.isLoading && <p className="state">{d('common.loading')}</p>}
          {pages.isError && <p className="banner banner-error">{pages.error.message}</p>}
          {pages.isSuccess && assets.length === 0 && <p className="muted dam-picker-empty">{search ? d('emptySearch') : d('empty')}</p>}
          <ul className="dam-grid dam-picker-grid" role="listbox" aria-multiselectable={multiple} aria-label={d('title')}>
            {assets.map((a) => {
              const isTaken = taken.has(a.id);
              const on = chosen.has(a.id);
              return (
                <li key={a.id} role="option" aria-selected={on} aria-disabled={isTaken}
                  className={`dam-card${on ? ' is-selected' : ''}${isTaken ? ' is-taken' : ''}`}>
                  <button type="button" className="dam-thumb" disabled={isTaken} onClick={() => toggle(a)} onDoubleClick={() => !multiple || onPick([a])} title={a.path}>
                    {a.thumbnail ? <img src={a.thumbnail} alt="" loading="lazy" /> : <span className="dam-fileicon"><DamIcon name={typeIcon(a.type)} size={30} /></span>}
                    {multiple && <span className="dam-pickmark" aria-hidden>{on ? '✓' : ''}</span>}
                  </button>
                  <div className="dam-card-foot">
                    <span className="dam-name" title={a.filename}>{a.filename}</span>
                    <span className="dam-meta">{tileMeta(a.extension, a.size)}</span>
                  </div>
                </li>
              );
            })}
          </ul>
          {remaining > 0 && (
            <div className="dam-more">
              <button type="button" className="btn" disabled={pages.isFetchingNextPage} onClick={() => pages.fetchNextPage()}>{d('more', { n: remaining })}</button>
            </div>
          )}
        </div>
      </div>
      {multiple && (
        <div className="dialog-actions dam-picker-foot">
          <span className="muted small grow">{d('selected', { n: chosen.size })}</span>
          <button type="button" className="btn" onClick={onClose}>{d('common.cancel')}</button>
          <button type="button" className="btn btn-primary" disabled={!chosen.size} onClick={() => onPick([...chosen.values()])}>{d('picker.use', { n: chosen.size })}</button>
        </div>
      )}
    </Dialog.Content>
  );
}
