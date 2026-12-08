import { useState } from 'react';
import * as Menu from '@radix-ui/react-dropdown-menu';
import { useFolders } from './api';
import { DamIcon } from './icons';
import { useDamText } from './text';
import type { AssetFolder } from './types';

interface Props {
  current: number;
  onOpen: (folder: { id: number; name: string }) => void;
  /** Without these the tree only browses, as in the asset picker. */
  onNew?: (parent: { id: number; name: string }) => void;
  onRename?: (folder: AssetFolder) => void;
  onDelete?: (folder: AssetFolder) => void;
  onDropAssets?: (folderId: number, ids: number[]) => void;
}

/** The folder panel: All assets, then the folders below the root, opened on demand. */
export function FolderTree(props: Props) {
  const d = useDamText();
  return (
    <nav className="dam-folders panel" aria-label={d('folders')}>
      <div className="dam-folders-head">
        <h2 className="dam-h">{d('folders')}</h2>
        {props.onNew && (
          <button type="button" className="icon-btn" aria-label={d('newFolder')} title={d('newFolder')} onClick={() => props.onNew?.({ id: props.current, name: '' })}>
            <span aria-hidden>+</span>
          </button>
        )}
      </div>
      <ul className="dam-tree" role="tree" aria-label={d('folders')}>
        <li role="treeitem" aria-selected={props.current === 1} aria-level={1}>
          <FolderDrop id={1} onDropAssets={props.onDropAssets}>
            <button type="button" className={`dam-folder${props.current === 1 ? ' is-on' : ''}`} onClick={() => props.onOpen({ id: 1, name: '' })}>
              <DamIcon name="stack" /> <span className="dam-folder-name">{d('all')}</span>
            </button>
          </FolderDrop>
        </li>
        <Branch parent={1} depth={1} {...props} />
      </ul>
    </nav>
  );
}

function Branch({ parent, depth, ...props }: Props & { parent: number; depth: number }) {
  const folders = useFolders(parent);
  return <>{(folders.data ?? []).map((f) => <Node key={f.id} folder={f} depth={depth} {...props} />)}</>;
}

function Node({ folder, depth, ...props }: Props & { folder: AssetFolder; depth: number }) {
  const d = useDamText();
  const [open, setOpen] = useState(false);
  const on = props.current === folder.id;
  return (
    <>
      <li role="treeitem" aria-selected={on} aria-level={depth + 1} aria-expanded={folder.hasChildren ? open : undefined}>
        <FolderDrop id={folder.id} onDropAssets={props.onDropAssets}>
          <div className={`dam-folder-row${on ? ' is-on' : ''}`} style={{ paddingLeft: depth * 14 }}>
            {folder.hasChildren ? (
              <button type="button" className="dam-twist" aria-label={d(open ? 'collapse' : 'expand', { name: folder.name })} onClick={() => setOpen(!open)}>
                {open ? '▾' : '▸'}
              </button>
            ) : <span className="dam-twist" />}
            <button type="button" className={`dam-folder${on ? ' is-on' : ''}`} onClick={() => props.onOpen({ id: folder.id, name: folder.name })} title={folder.path}>
              <DamIcon name="folder" /> <span className="dam-folder-name">{folder.name}</span>
            </button>
            {props.onNew && props.onRename && props.onDelete && <Menu.Root modal={false}>
              <Menu.Trigger asChild>
                <button type="button" className="icon-btn dam-folder-more" aria-label={d('folderActions', { name: folder.name })}><DamIcon name="more" /></button>
              </Menu.Trigger>
              <Menu.Portal>
                <Menu.Content className="menu" align="start" sideOffset={4}>
                  <Menu.Item className="menu-item" onSelect={() => props.onNew?.({ id: folder.id, name: folder.name })}>{d('newFolderIn', { name: folder.name })}</Menu.Item>
                  <Menu.Item className="menu-item" onSelect={() => props.onRename?.(folder)}>{d('renameFolder')}</Menu.Item>
                  <Menu.Separator className="menu-sep" />
                  <Menu.Item className="menu-item menu-danger" onSelect={() => props.onDelete?.(folder)}>{d('deleteFolder')}</Menu.Item>
                </Menu.Content>
              </Menu.Portal>
            </Menu.Root>}
          </div>
        </FolderDrop>
      </li>
      {open && <Branch parent={folder.id} depth={depth + 1} {...props} />}
    </>
  );
}

/** Tiles dragged onto a folder move there. */
function FolderDrop({ id, onDropAssets, children }: { id: number; onDropAssets: Props['onDropAssets']; children: React.ReactNode }) {
  const [over, setOver] = useState(false);
  return (
    <div className={over ? 'dam-drop-target' : undefined}
      onDragOver={(e) => { if (onDropAssets && e.dataTransfer.types.includes('application/x-catlyn-assets')) { e.preventDefault(); setOver(true); } }}
      onDragLeave={() => setOver(false)}
      onDrop={(e) => {
        setOver(false);
        const raw = e.dataTransfer.getData('application/x-catlyn-assets');
        if (!raw || !onDropAssets) return;
        e.preventDefault();
        e.stopPropagation();
        onDropAssets(id, JSON.parse(raw) as number[]);
      }}>
      {children}
    </div>
  );
}
