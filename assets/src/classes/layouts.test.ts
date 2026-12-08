import { describe, expect, it } from 'vitest';
import { classFields, fieldNode, hiddenFields, insideLocalized, localizedContainer, placeable, shownNames } from './layouts';
import { toEditTree } from './tree';
import type { DefNode } from './types';

const data = (name: string, fieldtype = 'input', extra: Partial<DefNode> = {}): DefNode => ({ datatype: 'data', fieldtype, name, title: name, ...extra });
const panel = (name: string, children: DefNode[]): DefNode => ({ datatype: 'layout', fieldtype: 'panel', name, children });

const master: DefNode = panel('catlyn_root', [
  panel('Base', [
    data('sku'),
    data('localizedfields', 'localizedfields', { children: [data('name'), data('description', 'textarea')] }),
    data('specs', 'block', { children: [data('specKey'), data('specValue')] }),
  ]),
  panel('Prices', [data('price', 'numeric')]),
]);

describe('custom layout helpers', () => {
  const fields = classFields(master);

  it('lists the class fields with their localized flag, block children inside the block', () => {
    expect([...fields.keys()]).toEqual(['sku', 'name', 'description', 'specs', 'price']);
    expect(fields.get('name')?.localized).toBe(true);
    expect(fields.get('sku')?.localized).toBe(false);
  });

  it('knows which fields a layout hides', () => {
    const layout = toEditTree(panel('catlyn_root', [panel('Short', [data('sku'), data('localizedfields', 'localizedfields', { children: [data('name')] })])]), false);
    expect([...shownNames(layout)]).toEqual(['sku', 'name']);
    expect(hiddenFields(layout, fields).map((f) => f.node.name)).toEqual(['description', 'specs', 'price']);
  });

  it('keeps localized fields inside a localized container and the others outside', () => {
    const layout = toEditTree(panel('catlyn_root', [panel('Short', [data('localizedfields', 'localizedfields', { children: [] })])]), false);
    const short = layout.children![0];
    const loc = short.children![0];
    expect(insideLocalized(layout, loc._id)).toBe(true);
    expect(placeable(layout, loc._id, data('name'), fields)).toBe(true);
    expect(placeable(layout, short._id, data('name'), fields)).toBe(false);
    expect(placeable(layout, loc._id, data('sku'), fields)).toBe(false);
    expect(placeable(layout, short._id, data('sku'), fields)).toBe(true);
    expect(placeable(layout, short._id, data('colour'), fields)).toBe(false);
    expect(placeable(layout, loc._id, panel('Group', []), fields)).toBe(true);
    expect(placeable(layout, loc._id, data('localizedfields', 'localizedfields'), fields)).toBe(false);
  });

  it('makes new nodes from class fields', () => {
    const block = fieldNode(fields.get('specs')!);
    expect(block.children?.map((c) => c.name)).toEqual(['specKey', 'specValue']);
    expect(block._origin).toBeUndefined();
    expect(fieldNode(fields.get('sku')!).children).toEqual([]);
    expect(localizedContainer(master)?.children).toEqual([]);
    expect(localizedContainer(panel('catlyn_root', [data('sku')]))).toBeNull();
  });
});
