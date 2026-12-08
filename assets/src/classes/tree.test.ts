import { describe, expect, it } from 'vitest';
import { canContain, duplicate, flatten, insert, move, newNode, pathOf, remove, renames, shift, toDefTree, toEditTree, update } from './tree';
import type { DefNode, TypeInfo } from './types';

const t = (type: string, kind: 'data' | 'layout', container = false): TypeInfo => ({ kind, type, group: '', container, allowIn: ['object'], defaults: { mandatory: false } });
const types = new Map(
  [t('panel', 'layout', true), t('tabpanel', 'layout', true), t('text', 'layout'), t('input', 'data'), t('localizedfields', 'data', true), t('block', 'data', true)].map((x) => [x.type, x]),
);

const doc: DefNode = {
  datatype: 'layout', fieldtype: 'panel', name: 'catlyn_root',
  children: [
    { datatype: 'layout', fieldtype: 'panel', name: 'General', children: [
      { datatype: 'data', fieldtype: 'input', name: 'sku' },
      { datatype: 'data', fieldtype: 'localizedfields', name: 'localizedfields', children: [{ datatype: 'data', fieldtype: 'input', name: 'name' }] },
    ] },
    { datatype: 'layout', fieldtype: 'panel', name: 'Media', children: [] },
  ],
};

describe('class tree', () => {
  it('round-trips the export format and drops editor keys', () => {
    const tree = toEditTree(doc);
    const withChildren = (n: DefNode): DefNode => ({ ...n, children: (n.children ?? []).map(withChildren) });
    expect(toDefTree(tree)).toEqual(withChildren(doc));
    expect(JSON.stringify(toDefTree(tree))).not.toContain('_id');
    expect(toDefTree(tree).children![1].children).toEqual([]);
  });

  it('gives server error paths', () => {
    const tree = toEditTree(doc);
    const name = tree.children![0].children![1].children![0];
    expect(pathOf(tree, name._id)).toBe('layout.0.1.0');
  });

  it('tracks renames of saved fields only', () => {
    let tree = toEditTree(doc);
    const sku = tree.children![0].children![0];
    tree = update(tree, sku._id, { name: 'articleNumber' });
    const fresh = newNode(types.get('input')!, tree, 'Input');
    tree = insert(tree, tree.children![1]._id, 0, fresh);
    tree = update(tree, fresh._id, { name: 'ean' });
    expect(renames(tree)).toEqual({ articleNumber: 'sku' });
  });

  it('names new nodes without clashes', () => {
    const tree = toEditTree(doc);
    expect(newNode(types.get('input')!, tree, 'x').name).toBe('input');
    const withInput = insert(tree, tree.children![1]._id, 0, newNode(types.get('input')!, tree, 'x'));
    expect(newNode(types.get('input')!, withInput, 'x').name).toBe('input1');
    expect(newNode(types.get('localizedfields')!, tree, 'x').children).toEqual([]);
  });

  it('moves within and across containers, and refuses moves into itself', () => {
    let tree = toEditTree(doc);
    const [general, media] = tree.children!;
    const sku = general.children![0];
    tree = move(tree, sku._id, media._id, 0, types);
    expect(tree.children![1].children!.map((c) => c.name)).toEqual(['sku']);
    expect(move(tree, general._id, general.children![0]._id, 0, types)).toBe(tree);

    // within one parent, the index is where it should end up counting the moved node
    tree = toEditTree(doc);
    const first = tree.children![0];
    tree = move(tree, first._id, tree._id, 2, types);
    expect(tree.children!.map((c) => c.name)).toEqual(['Media', 'General']);
  });

  it('keeps data fields out of the root and containers out of blocks', () => {
    const tree = toEditTree(doc);
    const input = { datatype: 'data', fieldtype: 'input' } as DefNode;
    expect(canContain(tree, input, types, true)).toBe(false);
    expect(canContain(tree.children![0], input, types, false)).toBe(true);
    const block = { ...newNode(types.get('block')!, tree, 'b') };
    expect(canContain(block, { datatype: 'data', fieldtype: 'localizedfields' }, types, false)).toBe(false);
    const loc = tree.children![0].children![1];
    expect(canContain(loc, { datatype: 'data', fieldtype: 'localizedfields' }, types, false)).toBe(false);
    expect(canContain(tree.children![0].children![0], input, types, false)).toBe(false);
    expect(move(tree, tree.children![0].children![0]._id, tree._id, 0, types)).toBe(tree);
  });

  it('shifts, removes, duplicates and flattens', () => {
    let tree = toEditTree(doc);
    tree = shift(tree, tree.children![1]._id, -1);
    expect(tree.children!.map((c) => c.name)).toEqual(['Media', 'General']);
    const general = tree.children![1];
    const copy = duplicate(general, tree);
    expect(copy.children![0].name).toBe('skuCopy');
    expect(copy.children![0]._origin).toBeUndefined();
    tree = remove(tree, general.children![0]._id);
    expect(flatten(tree, new Set()).map((r) => r.node.name)).toEqual(['catlyn_root', 'Media', 'General', 'localizedfields', 'name']);
    expect(flatten(tree, new Set([tree.children![1]._id])).length).toBe(3);
  });
});
