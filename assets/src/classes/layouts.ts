import { find, parentOf, toEditTree } from './tree';
import type { DefNode, EditNode } from './types';

/** A data field of the class, as a custom layout may show it. */
export interface ClassField {
  node: DefNode;
  localized: boolean;
}

/** Data fields of the saved class by name, in class order; block children belong to their block. */
export function classFields(master: DefNode): Map<string, ClassField> {
  const out = new Map<string, ClassField>();
  const walk = (n: DefNode, localized: boolean) => {
    if (n.datatype === 'data' && n.fieldtype !== 'localizedfields' && n.name) out.set(String(n.name), { node: n, localized });
    if (n.fieldtype === 'block') return;
    for (const c of n.children ?? []) walk(c, localized || n.fieldtype === 'localizedfields');
  };
  walk(master, false);
  return out;
}

/** Names of the fields a layout shows. */
export function shownNames(root: EditNode): Set<string> {
  const out = new Set<string>();
  const walk = (n: EditNode) => {
    if (n.datatype === 'data' && n.fieldtype !== 'localizedfields' && n.name) out.add(String(n.name));
    if (n.fieldtype !== 'block') (n.children ?? []).forEach(walk);
  };
  walk(root);
  return out;
}

/** Class fields the layout leaves out: the ones it hides. */
export function hiddenFields(root: EditNode, fields: Map<string, ClassField>): ClassField[] {
  const shown = shownNames(root);
  return [...fields.values()].filter((f) => !shown.has(String(f.node.name)));
}

/** Whether a node, or one of its parents, is a localized fields container. */
export function insideLocalized(root: EditNode, id: string): boolean {
  for (let n = find(root, id); n; n = parentOf(root, n._id)) {
    if (n.fieldtype === 'localizedfields') return true;
  }
  return false;
}

/** Localized fields only inside a localized fields container, the others only outside one. */
export function placeable(root: EditNode, parentId: string, child: DefNode, fields: Map<string, ClassField>): boolean {
  const inside = insideLocalized(root, parentId);
  if (child.fieldtype === 'localizedfields') return !inside;
  if (child.datatype !== 'data') return true;
  const field = fields.get(String(child.name));
  return !!field && field.localized === inside;
}

/** A class field as a new layout node; a block keeps its own fields. */
export function fieldNode(field: ClassField): EditNode {
  const { children, ...rest } = field.node;
  return toEditTree(field.node.fieldtype === 'block' ? field.node : { ...rest, ...(children ? { children: [] } : {}) }, false);
}

/** An empty localized fields container with the settings of the class's first one. */
export function localizedContainer(master: DefNode): EditNode | null {
  let found: DefNode | null = null;
  const walk = (n: DefNode) => {
    if (found) return;
    if (n.fieldtype === 'localizedfields') found = n;
    else (n.children ?? []).forEach(walk);
  };
  walk(master);
  if (!found) return null;
  return toEditTree({ ...(found as DefNode), children: [] }, false);
}
