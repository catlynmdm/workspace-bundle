import { describe, expect, it } from 'vitest';
import { fieldNames, removedFields } from './defs';
import { moveOption, patchSets, type SelectOptionSet } from './selectOptions';
import { patchLayouts } from './api';
import type { CustomLayoutDoc, CustomLayoutSummary } from './types';
import type { DefNode } from './types';

const f = (name: string, fieldtype = 'input', children?: DefNode[]): DefNode => ({ datatype: 'data', fieldtype, name, ...(children ? { children } : {}) });
const panel = (children: DefNode[]): DefNode => ({ datatype: 'layout', fieldtype: 'panel', name: 'root', children });

describe('definition fields', () => {
  it('lists data fields, not layout nodes, localized containers or block children', () => {
    const tree = panel([f('title'), f('localizedfields', 'localizedfields', [f('name')]), f('rows', 'block', [f('inner')])]);
    expect(fieldNames(tree)).toEqual(['title', 'name', 'rows']);
  });

  it('reports saved fields a draft dropped', () => {
    const saved = panel([f('a'), f('b'), f('c')]);
    expect(removedFields(saved, panel([f('a'), f('c'), f('d')]))).toEqual(['b']);
    expect(removedFields(saved, saved)).toEqual([]);
  });
});

describe('moveOption', () => {
  it('swaps with the neighbour and stops at the ends', () => {
    expect(moveOption(['a', 'b', 'c'], 1, -1)).toEqual(['b', 'a', 'c']);
    expect(moveOption(['a', 'b', 'c'], 1, 1)).toEqual(['a', 'c', 'b']);
    expect(moveOption(['a', 'b'], 0, -1)).toEqual(['a', 'b']);
    expect(moveOption(['a', 'b'], 1, 1)).toEqual(['a', 'b']);
  });
});

describe('patchLayouts', () => {
  const l = (id: string, isDefault = false): CustomLayoutSummary => ({ id, name: id, description: '', default: isDefault, modificationDate: 1, writable: true });
  const doc = (id: string, isDefault = false): CustomLayoutDoc => ({ ...l(id, isDefault), layoutDefinitions: { datatype: 'layout', fieldtype: 'panel', name: 'root' } });

  it('adds a new layout, replaces a saved one and drops a deleted one', () => {
    expect(patchLayouts([l('a')], doc('b'))?.map((x) => x.id)).toEqual(['a', 'b']);
    expect(patchLayouts([l('a'), l('b')], { ...doc('a'), name: 'A2' })?.map((x) => x.name)).toEqual(['A2', 'b']);
    expect(patchLayouts([l('a'), l('b')], undefined, 'a')?.map((x) => x.id)).toEqual(['b']);
    expect(patchLayouts(undefined, doc('a'))).toBeUndefined();
  });

  it('keeps one default and leaves out the layout tree', () => {
    const next = patchLayouts([l('a', true)], doc('b', true))!;
    expect(next.map((x) => x.default)).toEqual([false, true]);
    expect(next[1]).not.toHaveProperty('layoutDefinitions');
  });
});

describe('patchSets', () => {
  const set = (id: string, n = 0): SelectOptionSet => ({ id, group: '', enumName: `E\\${id}`, useTraits: '', implementsInterfaces: '', options: Array.from({ length: n }, (_, i) => ({ value: String(i), label: '', name: '' })), usage: [], writable: true });

  it('adds sorted by ID, replaces with the new count and removes', () => {
    const list = patchSets([], set('Size'));
    expect(patchSets(list, set('color')).map((x) => x.id)).toEqual(['color', 'Size']);
    expect(patchSets(list, set('Size', 3))[0].options).toBe(3);
    expect(patchSets(list, undefined, 'Size')).toEqual([]);
  });
});
