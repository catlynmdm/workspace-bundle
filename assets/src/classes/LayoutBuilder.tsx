import { useMemo, useRef, useState, type ReactNode } from 'react';
import * as Menu from '@radix-ui/react-dropdown-menu';
import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragMoveEvent,
  type DragStartEvent,
} from '@dnd-kit/core';
import { Icon } from '../layout/icons';
import { Confirm, Glyph } from '../access/ui';
import { NodeSettings } from './NodeSettings';
import { useClassText, type ClassKey } from './text';
import { fieldNode, hiddenFields, localizedContainer, placeable, type ClassField } from './layouts';
import { canContain, duplicate, find, toDefTree, toEditTree, flatten, insert, move, newNode, parentOf, paths, remove, shift, update, type FlatRow } from './tree';
import type { DefNode, EditNode, TypeInfo } from './types';

type Drop = { rowId: string; pos: 'before' | 'after' | 'inside' };

interface Props {
  root: EditNode;
  types: TypeInfo[];
  classes: { id: string; name: string }[];
  errors: Record<string, string>;
  disabled: boolean;
  onChange: (root: EditNode) => void;
  /** Set for a custom layout: the saved class it arranges, and its fields by name. */
  arrange?: { master: DefNode; fields: Map<string, ClassField> };
  /** Shown when the root is selected; the classic editor puts the class settings there. */
  rootSettings?: ReactNode;
}

const CLIP_KEY = 'catlyn.classEditor.clipboard';
const readClip = (): DefNode | null => {
  try {
    const v = JSON.parse(window.localStorage.getItem(CLIP_KEY) ?? 'null') as DefNode | null;
    return v && typeof v === 'object' && v.fieldtype ? v : null;
  } catch {
    return null;
  }
};

const GROUP_ORDER = ['layout', 'text', 'number', 'date', 'select', 'media', 'relation', 'structured', 'geo', 'other'];

export function LayoutBuilder({ root, types, classes, errors, disabled, onChange, arrange, rootSettings }: Props) {
  const { c, typeName } = useClassText();
  const byType = useMemo(() => new Map(types.map((t) => [t.type, t])), [types]);
  const [selected, setSelected] = useState<string>(root._id);
  const [collapsed, setCollapsed] = useState<Set<string>>(new Set());
  const [drop, setDrop] = useState<Drop | null>(null);
  const [dragging, setDragging] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<EditNode | null>(null);
  const pointer = useRef(0);

  const rows = flatten(root, collapsed);
  const pathMap = useMemo(() => paths(root), [root]);
  const selectedNode = find(root, selected) ?? root;
  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 4 } }), useSensor(KeyboardSensor));
  // a custom layout adds no data fields of its own: it takes them from the class
  const palette = useMemo(() => (arrange ? types.filter((t) => t.kind === 'layout') : types), [arrange, types]);
  const hidden = arrange ? hiddenFields(root, arrange.fields) : [];
  const container = useMemo(() => (arrange ? localizedContainer(arrange.master) : null), [arrange]);
  const allowed = (parent: EditNode, child: DefNode, isRoot: boolean) =>
    canContain(parent, child, byType, isRoot) && (!arrange || placeable(root, parent._id, child, arrange.fields));
  const errorIn = (node: EditNode) => {
    const p = pathMap.get(node._id);
    // its own keys (layout.0.2.name), not those of its children (layout.0.2.1.name)
    return !!p && Object.keys(errors).some((k) => k.startsWith(`${p}.`) && !/^\d/.test(k.slice(p.length + 1)));
  };

  /** Where a dragged node or a new type would go for a drop target, or null when it may not. */
  const resolve = (target: Drop, child: DefNode): { parentId: string; index: number } | null => {
    const row = rows.find((r) => r.node._id === target.rowId);
    if (!row) return null;
    if (target.pos === 'inside' || row.parentId === null) {
      return allowed(row.node, child, row.parentId === null) ? { parentId: row.node._id, index: row.node.children?.length ?? 0 } : null;
    }
    const parent = find(root, row.parentId)!;
    return allowed(parent, child, parent._id === root._id) ? { parentId: parent._id, index: row.index + (target.pos === 'after' ? 1 : 0) } : null;
  };

  const add = (type: TypeInfo, at?: { parentId: string; index: number }) => place(newNode(type, root, typeName(type.type)), typeName(type.type), at);
  const nodeOf = (key: string): EditNode | null => {
    if (key === 'localizedfields') return arrange ? localizedContainer(arrange.master) : null;
    const f = arrange?.fields.get(key);
    return f ? fieldNode(f) : null;
  };

  const place = (node: EditNode, what: string, at?: { parentId: string; index: number }) => {
    let target = at;
    if (!target) {
      // into the selected container, else after the selected node
      const sel = selectedNode;
      if (allowed(sel, node, sel._id === root._id)) target = { parentId: sel._id, index: sel.children?.length ?? 0 };
      else {
        const parent = parentOf(root, sel._id);
        if (parent && allowed(parent, node, parent._id === root._id)) target = { parentId: parent._id, index: (parent.children ?? []).findIndex((x) => x._id === sel._id) + 1 };
      }
    }
    if (!target) {
      setNotice(c('palette.cannot', { type: what, target: selectedNode === root ? c('tree.root') : String(selectedNode.title || selectedNode.name) }));
      return;
    }
    setNotice(null);
    onChange(insert(root, target.parentId, target.index, node));
    setCollapsed((s) => { const n = new Set(s); n.delete(target!.parentId); return n; });
    setSelected(node._id);
  };

  const onDragStart = (e: DragStartEvent) => {
    setDragging(String(e.active.id));
    pointer.current = (e.activatorEvent as PointerEvent).clientY ?? 0;
  };
  const onDragMove = (e: DragMoveEvent) => {
    const over = e.over;
    if (!over) return setDrop(null);
    const y = pointer.current + e.delta.y;
    const rect = over.rect;
    const rel = (y - rect.top) / Math.max(1, rect.height);
    const rowId = String(over.id).replace(/^row:/, '');
    const node = find(root, rowId);
    const container = !!node && (node._id === root._id || !!byType.get(node.fieldtype)?.container);
    setDrop({ rowId, pos: container && rel > 0.25 && rel < 0.75 ? 'inside' : rel < 0.5 ? 'before' : 'after' });
  };
  const onDragEnd = (e: DragEndEvent) => {
    const id = String(e.active.id);
    const target = drop;
    setDragging(null);
    setDrop(null);
    if (!target || !e.over) return;
    if (id.startsWith('field:')) {
      const node = nodeOf(id.slice(6));
      if (!node) return;
      const at = resolve(target, node);
      if (at) place(node, label(node), at);
      else setNotice(c('palette.cannot', { type: label(node), target: String(find(root, target.rowId)?.title ?? '') }));
      return;
    }
    if (id.startsWith('type:')) {
      const type = byType.get(id.slice(5));
      if (!type) return;
      const at = resolve(target, { datatype: type.kind, fieldtype: type.type });
      if (at) add(type, at);
      else setNotice(c('palette.cannot', { type: typeName(type.type), target: String(find(root, target.rowId)?.title ?? '') }));
      return;
    }
    const nodeId = id.replace(/^node:/, '');
    const node = find(root, nodeId);
    if (!node || nodeId === target.rowId) return;
    const at = resolve(target, node);
    if (at) onChange(move(root, nodeId, at.parentId, at.index, byType));
    else if (arrange) setNotice(c('layouts.cannotMove', { name: label(node) }));
  };

  const savedInside = (n: EditNode): string[] => [...(n._origin ? [n._origin] : []), ...(n.children ?? []).flatMap(savedInside)];
  // leaving a field out of a custom layout only hides it
  const askDelete = (n: EditNode) => (!arrange && savedInside(n).length ? setDeleting(n) : doDelete(n));
  const doDelete = (n: EditNode) => {
    const parent = parentOf(root, n._id);
    onChange(remove(root, n._id));
    setSelected(parent?._id ?? root._id);
    setDeleting(null);
  };

  // copy and paste, between classes too, like the classic editor
  const [clip, setClip] = useState<DefNode | null>(() => readClip());
  const copy = (n: EditNode) => {
    const def = toDefTree(n);
    window.localStorage.setItem(CLIP_KEY, JSON.stringify(def));
    setClip(def);
  };
  const paste = (into: EditNode) => {
    if (!clip) return;
    const node = arrange ? toEditTree(clip, false) : duplicate(toEditTree(clip, false), root);
    place(node, label(node), { parentId: into._id, index: into.children?.length ?? 0 });
  };
  const addInto = (into: EditNode, node: EditNode, what: string) => {
    if (allowed(into, node, into._id === root._id)) place(node, what, { parentId: into._id, index: into.children?.length ?? 0 });
    else setNotice(c('palette.cannot', { type: what, target: label(into) }));
  };

  /** The classic editor's context menu: add layout and data components, copy, paste, delete. */
  const menuFor = (n: EditNode): ReactNode => {
    const isRoot = n._id === root._id;
    const isContainer = isRoot || !!byType.get(n.fieldtype)?.container;
    const layoutTypes = palette.filter((t) => t.kind === 'layout');
    const dataGroups = arrange ? [] : GROUP_ORDER.map((g) => [g, palette.filter((t) => t.kind === 'data' && t.group === g)] as const).filter(([, l]) => l.length);
    const fits = (t: TypeInfo) => allowed(n, { datatype: t.kind, fieldtype: t.type }, isRoot);
    const item = (key: string, text: ReactNode, onSelect: () => void, icon?: string | null, danger = false) => (
      <Menu.Item key={key} className={`menu-item ce-menu-item${danger ? ' menu-danger' : ''}`} onSelect={onSelect}>
        {icon !== undefined && <TypeIcon src={icon} kind="layout" />}{text}
      </Menu.Item>
    );
    return (
      <>
        {isContainer && layoutTypes.some(fits) && (
          <Menu.Sub>
            <Menu.SubTrigger className="menu-item ce-menu-item ce-menu-sub">{c('menu.addLayout')}</Menu.SubTrigger>
            <Menu.Portal>
              <Menu.SubContent className="menu menu-scroll" sideOffset={4}>
                {layoutTypes.filter(fits).map((t) => item(t.type, typeName(t.type), () => addInto(n, newNode(t, root, typeName(t.type)), typeName(t.type)), t.icon ?? null))}
              </Menu.SubContent>
            </Menu.Portal>
          </Menu.Sub>
        )}
        {isContainer && dataGroups.some(([, l]) => l.some(fits)) && (
          <Menu.Sub>
            <Menu.SubTrigger className="menu-item ce-menu-item ce-menu-sub">{c('menu.addData')}</Menu.SubTrigger>
            <Menu.Portal>
              <Menu.SubContent className="menu" sideOffset={4}>
                {dataGroups.filter(([, l]) => l.some(fits)).map(([g, l]) => (
                  <Menu.Sub key={g}>
                    <Menu.SubTrigger className="menu-item ce-menu-item ce-menu-sub">{c(`palette.group.${g}` as ClassKey)}</Menu.SubTrigger>
                    <Menu.Portal>
                      <Menu.SubContent className="menu menu-scroll" sideOffset={4}>
                        {l.filter(fits).map((t) => item(t.type, typeName(t.type), () => addInto(n, newNode(t, root, typeName(t.type)), typeName(t.type)), t.icon ?? null))}
                      </Menu.SubContent>
                    </Menu.Portal>
                  </Menu.Sub>
                ))}
              </Menu.SubContent>
            </Menu.Portal>
          </Menu.Sub>
        )}
        {arrange && isContainer && hidden.some((f) => allowed(n, f.node, isRoot)) && (
          <Menu.Sub>
            <Menu.SubTrigger className="menu-item ce-menu-item ce-menu-sub">{c('layouts.show')}</Menu.SubTrigger>
            <Menu.Portal>
              <Menu.SubContent className="menu menu-scroll" sideOffset={4}>
                {hidden.filter((f) => allowed(n, f.node, isRoot)).map((f) =>
                  item(String(f.node.name), String(f.node.title || f.node.name), () => addInto(n, fieldNode(f), String(f.node.title || f.node.name)), byType.get(f.node.fieldtype)?.icon ?? null))}
              </Menu.SubContent>
            </Menu.Portal>
          </Menu.Sub>
        )}
        {isContainer && <Menu.Separator className="menu-sep" />}
        {!isRoot && item('copy', c('menu.copy'), () => copy(n))}
        {isContainer && clip && allowed(n, clip, isRoot) && item('paste', c('menu.paste', { name: String(clip.title || clip.name || typeName(clip.fieldtype)) }), () => paste(n))}
        {!isRoot && !arrange && item('duplicate', c('tree.duplicate'), () => { const parent = parentOf(root, n._id)!; const dup = duplicate(n, root); onChange(insert(root, parent._id, (parent.children ?? []).findIndex((x) => x._id === n._id) + 1, dup)); setSelected(dup._id); })}
        {!isRoot && item('delete', arrange && n.datatype === 'data' ? c('layouts.hide') : c('tree.delete'), () => askDelete(n), undefined, !(arrange && n.datatype === 'data'))}
      </>
    );
  };

  const ghost = (id: string) => {
    if (id.startsWith('type:')) return typeName(id.slice(5));
    if (id.startsWith('field:')) return id.slice(6) === 'localizedfields' ? typeName('localizedfields') : String(arrange?.fields.get(id.slice(6))?.node.title || id.slice(6));
    return label(find(root, id.slice(5)) ?? root);
  };
  const label = (n: EditNode) => (n._id === root._id ? c('tree.root') : String(n.title || n.name || typeName(n.fieldtype)));

  return (
    <DndContext sensors={sensors} onDragStart={onDragStart} onDragMove={onDragMove} onDragEnd={onDragEnd} onDragCancel={() => { setDragging(null); setDrop(null); }}>
      <div className="ce-builder">
        {arrange ? (
          <div className="ce-palette">
            <FieldShelf hidden={hidden} container={container} icons={byType} disabled={disabled}
              onAdd={(key) => { const n = nodeOf(key); if (n) place(n, label(n)); }} />
            <Palette types={palette} disabled={disabled} onAdd={(t) => add(t)} embedded />
          </div>
        ) : (
          <Palette types={types} disabled={disabled} onAdd={(t) => add(t)} />
        )}

        <section className="ce-tree" aria-label={c('tree.title')}>
          <h2 className="ce-h">{c('tree.title')}</h2>
          {notice && <p className="notice ce-warn" role="status">{notice}</p>}
          <ul className="ce-rows" role="tree" aria-label={c('tree.title')}>
            {rows.map((row) => (
              <TreeRow key={row.node._id} row={row} label={label(row.node)} root={root} byType={byType} selected={selected === row.node._id} arranging={!!arrange}
                collapsed={collapsed.has(row.node._id)} drop={drop?.rowId === row.node._id ? drop.pos : null} hasError={errorIn(row.node)} disabled={disabled}
                onSelect={() => setSelected(row.node._id)}
                onToggle={() => setCollapsed((s) => { const n = new Set(s); if (n.has(row.node._id)) n.delete(row.node._id); else n.add(row.node._id); return n; })}
                onShift={(d) => onChange(shift(root, row.node._id, d))}
                onDuplicate={() => {
                  const parent = parentOf(root, row.node._id)!;
                  const copy = duplicate(row.node, root);
                  onChange(insert(root, parent._id, row.index + 1, copy));
                  setSelected(copy._id);
                }}
                onDelete={() => askDelete(row.node)} menu={() => menuFor(row.node)} onMenu={() => setSelected(row.node._id)} />
            ))}
          </ul>
          {(root.children ?? []).length === 0 && <p className="state">{c('tree.empty')}</p>}
        </section>

        <section className="ce-side" aria-label={c('settings.heading')}>
          <h2 className="ce-h">{c('settings.heading')}</h2>
          {selectedNode._id === root._id ? (
            rootSettings ?? <p className="muted">{c('settings.none')}</p>
          ) : (
            <NodeSettings key={selectedNode._id} node={selectedNode} overridesOnly={!!arrange && selectedNode.datatype === 'data'} type={byType.get(selectedNode.fieldtype)} classes={classes} errors={errors}
              path={pathMap.get(selectedNode._id) ?? ''} disabled={disabled} onChange={(patch) => onChange(update(root, selectedNode._id, patch))} />
          )}
        </section>
      </div>
      <DragOverlay>{dragging ? <div className="ce-ghost">{ghost(dragging)}</div> : null}</DragOverlay>
      <Confirm open={!!deleting} danger title={c('tree.deleteTitle', { name: deleting ? label(deleting) : '' })} action={c('tree.delete')}
        body={deleting ? c('tree.deleteBody', { fields: savedInside(deleting).join(', ') }) : ''}
        onClose={() => setDeleting(null)} onConfirm={() => deleting && doDelete(deleting)} />
    </DndContext>
  );
}

function Palette({ types, disabled, onAdd, embedded }: { types: TypeInfo[]; disabled: boolean; onAdd: (t: TypeInfo) => void; embedded?: boolean }) {
  const { c, typeName } = useClassText();
  const [q, setQ] = useState('');
  const visible = types.filter((t) => !q || `${t.type} ${typeName(t.type)}`.toLowerCase().includes(q.toLowerCase()));
  const groups = GROUP_ORDER.map((g) => [g, visible.filter((t) => t.group === g)] as const).filter(([, list]) => list.length);
  return (
    <section className={embedded ? undefined : 'ce-palette'} aria-label={c('palette.title')}>
      <h2 className="ce-h">{c('palette.title')}</h2>
      <input className="input input-sm" type="search" placeholder={c('palette.search')} aria-label={c('palette.search')} value={q} onChange={(e) => setQ(e.target.value)} />
      <p className="muted small">{c('palette.hint')}</p>
      {groups.map(([g, list]) => (
        <div key={g} className="ce-pgroup">
          <h3 className="ce-pgroup-title">{c(`palette.group.${g}` as ClassKey)}</h3>
          <ul>
            {list.map((t) => <PaletteItem key={t.type} type={t} label={typeName(t.type)} disabled={disabled} onAdd={() => onAdd(t)} />)}
          </ul>
        </div>
      ))}
    </section>
  );
}

/** Class fields a custom layout leaves out, to put back. */
function FieldShelf({ hidden, container, icons, disabled, onAdd }: { hidden: ClassField[]; container: EditNode | null; icons: Map<string, TypeInfo>; disabled: boolean; onAdd: (key: string) => void }) {
  const { c, typeName } = useClassText();
  return (
    <section className="ce-shelf" aria-label={c('layouts.fields')}>
      <h2 className="ce-h">{c('layouts.fields')}</h2>
      <p className="muted small">{c('layouts.fieldsHint')}</p>
      <ul>
        {container && <ShelfItem id="localizedfields" icon={icons.get('localizedfields')?.icon} label={typeName('localizedfields')} sub={c('layouts.container')} disabled={disabled} onAdd={() => onAdd('localizedfields')} />}
        {hidden.map((f) => (
          <ShelfItem key={String(f.node.name)} id={String(f.node.name)} icon={icons.get(f.node.fieldtype)?.icon} label={String(f.node.title || f.node.name)}
            sub={`${f.node.name}${f.localized ? ` · ${c('layouts.localized')}` : ''}`} disabled={disabled} onAdd={() => onAdd(String(f.node.name))} />
        ))}
      </ul>
      {hidden.length === 0 && <p className="state small">{c('layouts.allShown')}</p>}
    </section>
  );
}

function ShelfItem({ id, label, sub, icon, disabled, onAdd }: { id: string; label: string; sub: string; icon?: string | null; disabled: boolean; onAdd: () => void }) {
  const { c } = useClassText();
  const { attributes, listeners, setNodeRef } = useDraggable({ id: `field:${id}`, disabled });
  return (
    <li>
      <button ref={setNodeRef} type="button" className="ce-pitem is-data" disabled={disabled} onClick={onAdd} {...listeners} {...attributes}
        aria-label={`${c('layouts.show')}: ${label}`}>
        <TypeIcon src={icon} kind="data" /> <span className="ce-shelf-label">{label}</span> <code className="ce-row-name">{sub}</code>
      </button>
    </li>
  );
}

/** The type's icon from the classic editor, or a plain mark when it has none. */
function TypeIcon({ src, kind }: { src?: string | null; kind: 'data' | 'layout' }) {
  return src
    ? <img className="ce-type-icon" src={src} alt="" width={16} height={16} />
    : <span className={`ce-kind is-${kind}`} aria-hidden>{kind === 'layout' ? '▤' : '•'}</span>;
}

function PaletteItem({ type, label, disabled, onAdd }: { type: TypeInfo; label: string; disabled: boolean; onAdd: () => void }) {
  const { attributes, listeners, setNodeRef } = useDraggable({ id: `type:${type.type}`, disabled });
  return (
    <li>
      <button ref={setNodeRef} type="button" className={`ce-pitem is-${type.kind}`} disabled={disabled} onClick={onAdd} {...listeners} {...attributes}
        title={type.type}>
        <TypeIcon src={type.icon} kind={type.kind} /> {label}
      </button>
    </li>
  );
}

function TreeRow({ row, label, root, byType, selected, arranging, collapsed, drop, hasError, disabled, onSelect, onToggle, onShift, onDuplicate, onDelete, menu, onMenu }: {
  row: FlatRow; label: string; root: EditNode; byType: Map<string, TypeInfo>; selected: boolean; arranging: boolean; collapsed: boolean;
  drop: Drop['pos'] | null; hasError: boolean; disabled: boolean;
  onSelect: () => void; onToggle: () => void; onShift: (d: -1 | 1) => void; onDuplicate: () => void; onDelete: () => void;
  menu: () => ReactNode; onMenu: () => void;
}) {
  const [menuOpen, setMenuOpen] = useState(false);
  const { c, typeName } = useClassText();
  const n = row.node;
  const isRoot = row.parentId === null;
  const container = isRoot || !!byType.get(n.fieldtype)?.container;
  const drag = useDraggable({ id: `node:${n._id}`, disabled: disabled || isRoot });
  const dropZone = useDroppable({ id: `row:${n._id}` });
  const siblings = isRoot ? [] : find(root, row.parentId!)?.children ?? [];
  const isNew = !arranging && n.datatype === 'data' && n.fieldtype !== 'localizedfields' && !n._origin;
  const renamed = !arranging && !!n._origin && n._origin !== n.name;
  const extras = [n.noteditable && c('settings.noteditable'), n.invisible && c('settings.invisible')].filter(Boolean) as string[];

  return (
    <li role="treeitem" aria-selected={selected} aria-expanded={container ? !collapsed : undefined} aria-level={row.depth + 1}
      className={`ce-row${selected ? ' is-on' : ''}${drop ? ` drop-${drop}` : ''}${drag.isDragging ? ' is-dragging' : ''}${hasError ? ' has-error' : ''}`}
      ref={dropZone.setNodeRef} style={{ paddingLeft: 8 + row.depth * 18 }}
      onContextMenu={(e) => { if (disabled) return; e.preventDefault(); onMenu(); setMenuOpen(true); }}>
      {container && !isRoot ? (
        <button type="button" className="icon-btn ce-toggle" aria-label={c(collapsed ? 'tree.expand' : 'tree.collapse', { name: label })} onClick={onToggle}>
          <Icon name={collapsed ? 'chevronRight' : 'chevronDown'} size={14} />
        </button>
      ) : <span className="ce-toggle" />}
      <button type="button" className="ce-row-main" onClick={onSelect} ref={drag.setNodeRef} {...drag.listeners} {...drag.attributes}>
        <TypeIcon src={(typeof n.icon === 'string' && n.icon) || byType.get(isRoot ? 'panel' : n.fieldtype)?.icon} kind={n.datatype} />
        <span className="ce-row-label">{label}</span>
        {!isRoot && n.datatype === 'data' && n.name && <code className="ce-row-name">{String(n.name)}</code>}
        {!isRoot && <span className="ce-row-type">{typeName(n.fieldtype)}</span>}
        {isNew && <span className="tag tag-xs ce-new">{c('tree.new')}</span>}
        {renamed && <span className="tag tag-xs ce-renamed">{c('tree.renamed')}</span>}
        {arranging && extras.map((x) => <span key={x} className="tag tag-xs">{x}</span>)}
        {hasError && <span className="ce-err" title={c('tree.hasError')}><Icon name="alert" size={14} /><span className="sr-only">{c('tree.hasError')}</span></span>}
      </button>
      {!disabled && (
        <span className={`ce-row-actions${menuOpen ? ' is-open' : ''}`}>
          <Menu.Root open={menuOpen} onOpenChange={setMenuOpen} modal={false}>
            <Menu.Trigger asChild>
              <button type="button" className="icon-btn" aria-label={`${c('menu.more')}: ${label}`}><Glyph name="plus" size={14} /></button>
            </Menu.Trigger>
            <Menu.Portal>
              <Menu.Content className="menu" align="end" sideOffset={4}>{menuOpen && menu()}</Menu.Content>
            </Menu.Portal>
          </Menu.Root>
        </span>
      )}
      {!isRoot && !disabled && (
        <span className="ce-row-actions">
          <button type="button" className="icon-btn" aria-label={`${c('tree.up')}: ${label}`} disabled={row.index === 0} onClick={() => onShift(-1)}>↑</button>
          <button type="button" className="icon-btn" aria-label={`${c('tree.down')}: ${label}`} disabled={row.index >= siblings.length - 1} onClick={() => onShift(1)}>↓</button>
          {!arranging && <button type="button" className="icon-btn" aria-label={`${c('tree.duplicate')}: ${label}`} onClick={onDuplicate}><Glyph name="copy" size={14} /></button>}
          {arranging && n.datatype === 'data' ? (
            <button type="button" className="icon-btn" aria-label={`${c('layouts.hide')}: ${label}`} title={c('layouts.hide')} onClick={onDelete}><Icon name="eyeOff" size={14} /></button>
          ) : (
            <button type="button" className="icon-btn icon-danger" aria-label={`${c('tree.delete')}: ${label}`} onClick={onDelete}><Glyph name="bin" size={14} /></button>
          )}
        </span>
      )}
    </li>
  );
}
