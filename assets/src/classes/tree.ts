import type { ClassDocument, DefNode, EditNode, TypeInfo } from './types';

let counter = 0;
const nextId = () => `n${++counter}`;

/** Gives every node an id, and remembers the saved name of each data field to notice renames. */
export function toEditTree(node: DefNode, saved = true): EditNode {
  const children = (node.children ?? (node as { childs?: DefNode[] }).childs ?? []).filter(Boolean);
  const out: EditNode = { ...node, _id: nextId(), children: children.map((c) => toEditTree(c, saved)) };
  delete (out as { childs?: unknown }).childs;
  if (saved && node.datatype === 'data' && node.fieldtype !== 'localizedfields' && node.name) out._origin = node.name;
  return out;
}

/** Back to the export format, without the editor's own keys. */
export function toDefTree(node: EditNode): DefNode {
  const { _id, _origin, children, ...rest } = node;
  void _id;
  void _origin;
  return { ...rest, children: (children ?? []).map(toDefTree) };
}

export function toDocument(base: ClassDocument, root: EditNode): ClassDocument {
  return { ...base, layoutDefinitions: toDefTree(root) };
}

export function find(root: EditNode, id: string): EditNode | null {
  if (root._id === id) return root;
  for (const c of root.children ?? []) {
    const hit = find(c, id);
    if (hit) return hit;
  }
  return null;
}

export function parentOf(root: EditNode, id: string): EditNode | null {
  for (const c of root.children ?? []) {
    if (c._id === id) return root;
    const hit = parentOf(c, id);
    if (hit) return hit;
  }
  return null;
}

/** The server's error key for a node: layout.0.2 is the third child of the first child of the root. */
export function pathOf(root: EditNode, id: string, prefix = 'layout'): string | null {
  if (root._id === id) return prefix;
  const children = root.children ?? [];
  for (let i = 0; i < children.length; i++) {
    const hit = pathOf(children[i], id, `${prefix}.${i}`);
    if (hit) return hit;
  }
  return null;
}

/** node id => path, for showing server errors next to the right node. */
export function paths(root: EditNode): Map<string, string> {
  const out = new Map<string, string>();
  const walk = (n: EditNode, p: string) => {
    out.set(n._id, p);
    (n.children ?? []).forEach((c, i) => walk(c, `${p}.${i}`));
  };
  walk(root, 'layout');
  return out;
}

const isLocalized = (n: EditNode) => n.datatype === 'data' && n.fieldtype === 'localizedfields';

/** What may go where: the root takes layout only, containers take what Catlyn can nest. */
export function canContain(parent: EditNode, child: DefNode, types: Map<string, TypeInfo>, isRoot: boolean): boolean {
  const info = types.get(parent.fieldtype);
  if (!isRoot && !info?.container) return false;
  if (isRoot) return child.datatype === 'layout';
  if (parent.fieldtype === 'block') return child.datatype === 'data' && !types.get(child.fieldtype)?.container;
  if (isLocalized(parent)) return child.fieldtype !== 'localizedfields';
  return true;
}

function contains(node: EditNode, id: string): boolean {
  return node._id === id || (node.children ?? []).some((c) => contains(c, id));
}

function map(node: EditNode, fn: (n: EditNode) => EditNode): EditNode {
  const next = fn(node);
  return next.children ? { ...next, children: next.children.map((c) => map(c, fn)) } : next;
}

export function update(root: EditNode, id: string, patch: Record<string, unknown>): EditNode {
  return map(root, (n) => (n._id === id ? { ...n, ...patch } : n));
}

export function remove(root: EditNode, id: string): EditNode {
  return map(root, (n) => (n.children ? { ...n, children: n.children.filter((c) => c._id !== id) } : n));
}

export function insert(root: EditNode, parentId: string, index: number, node: EditNode): EditNode {
  return map(root, (n) => {
    if (n._id !== parentId) return n;
    const children = [...(n.children ?? [])];
    children.splice(Math.max(0, Math.min(index, children.length)), 0, node);
    return { ...n, children };
  });
}

/** Moves a node; refused (same tree back) when it would land inside itself or where it may not go. */
export function move(root: EditNode, id: string, parentId: string, index: number, types: Map<string, TypeInfo>): EditNode {
  const node = find(root, id);
  const target = find(root, parentId);
  if (!node || !target || contains(node, parentId) || !canContain(target, node, types, target._id === root._id)) return root;
  const from = parentOf(root, id);
  let at = index;
  if (from?._id === parentId) {
    const old = (from.children ?? []).findIndex((c) => c._id === id);
    if (old < index) at -= 1;
  }
  return insert(remove(root, id), parentId, at, node);
}

/** One step up or down among siblings; for keyboard users. */
export function shift(root: EditNode, id: string, delta: -1 | 1): EditNode {
  const parent = parentOf(root, id);
  if (!parent) return root;
  const children = [...(parent.children ?? [])];
  const i = children.findIndex((c) => c._id === id);
  const j = i + delta;
  if (j < 0 || j >= children.length) return root;
  [children[i], children[j]] = [children[j], children[i]];
  return update(root, parent._id, { children });
}

export function allNames(root: EditNode): Set<string> {
  const out = new Set<string>();
  const walk = (n: EditNode) => {
    if (n.name) out.add(String(n.name).toLowerCase());
    (n.children ?? []).forEach(walk);
  };
  walk(root);
  return out;
}

/** A new node of a type, with its defaults and a free name such as input2. */
export function newNode(type: TypeInfo, root: EditNode, title: string): EditNode {
  const taken = allNames(root);
  let name = type.type === 'localizedfields' ? 'localizedfields' : type.type;
  for (let i = 1; type.type !== 'localizedfields' && taken.has(name.toLowerCase()); i++) name = `${type.type}${i}`;
  return {
    ...(type.defaults as Partial<DefNode>),
    datatype: type.kind,
    fieldtype: type.type,
    name,
    title,
    _id: nextId(),
    ...(type.container ? { children: [] } : {}),
  } as EditNode;
}

/** A copy with new ids and no saved names, so it counts as new fields. */
export function duplicate(node: EditNode, root: EditNode): EditNode {
  const taken = allNames(root);
  const copy = (n: EditNode): EditNode => {
    let name = n.name ?? null;
    if (name && n.datatype === 'data' && n.fieldtype !== 'localizedfields') {
      let candidate = `${name}Copy`;
      for (let i = 2; taken.has(candidate.toLowerCase()); i++) candidate = `${name}Copy${i}`;
      taken.add(candidate.toLowerCase());
      name = candidate;
    }
    const { _origin, ...rest } = n;
    void _origin;
    return { ...rest, name, _id: nextId(), children: n.children?.map(copy) };
  };
  return copy(node);
}

/** new name => saved name, for every data field whose name was edited. */
export function renames(root: EditNode): Record<string, string> {
  const out: Record<string, string> = {};
  const walk = (n: EditNode) => {
    if (n._origin && n.name && n.name !== n._origin) out[String(n.name)] = n._origin;
    (n.children ?? []).forEach(walk);
  };
  walk(root);
  return out;
}

export interface FlatRow {
  node: EditNode;
  depth: number;
  parentId: string | null;
  index: number;
}

/** The tree as rows, skipping the children of collapsed nodes. */
export function flatten(root: EditNode, collapsed: Set<string>): FlatRow[] {
  const out: FlatRow[] = [];
  const walk = (n: EditNode, depth: number, parentId: string | null, index: number) => {
    out.push({ node: n, depth, parentId, index });
    if (!collapsed.has(n._id)) (n.children ?? []).forEach((c, i) => walk(c, depth + 1, n._id, i));
  };
  walk(root, 0, null, 0);
  return out;
}

export function countFields(root: EditNode): number {
  let n = 0;
  const walk = (x: EditNode) => {
    if (x.datatype === 'data' && x.fieldtype !== 'localizedfields') n++;
    (x.children ?? []).forEach(walk);
  };
  walk(root);
  return n;
}
