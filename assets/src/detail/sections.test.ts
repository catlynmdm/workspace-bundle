import { describe, expect, it } from 'vitest';
import type { LayoutNode } from '../api/types';
import { buildSections } from './sections';

const layout: LayoutNode[] = [
  {
    kind: 'tabpanel',
    name: 'tabs',
    children: [
      { kind: 'panel', name: 'general', title: 'General', icon: '/icons/info.svg', children: [{ kind: 'field', field: 'name' }] },
      { kind: 'panel', name: 'associations', title: 'Associations', children: [{ kind: 'field', field: 'related' }, { kind: 'field', field: 'upSell' }] },
      { kind: 'panel', name: 'logistics', title: 'Logistics', children: [{ kind: 'field', field: 'weight' }] },
    ],
  },
];

describe('buildSections', () => {
  it('keeps the panel icon and shows fields by default', () => {
    const [general] = buildSections(layout);
    expect(general).toMatchObject({ id: 'general', icon: '/icons/info.svg', display: 'fields', fields: ['name'] });
  });

  it('applies tabs display and the configured order', () => {
    const sections = buildSections(layout, [{ id: 'associations', display: 'tabs' }, { id: 'general' }]);
    expect(sections.map((s) => s.id)).toEqual(['associations', 'general', 'logistics']);
    expect(sections[0]).toMatchObject({ display: 'tabs', fields: ['related', 'upSell'] });
  });
});
