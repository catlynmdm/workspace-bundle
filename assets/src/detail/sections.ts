import type { DetailSectionConfig, LayoutNode } from '../api/types';

export type SectionItem =
  | { kind: 'field'; name: string }
  | { kind: 'text'; html: string }
  | { kind: 'block'; title: string | null; icon?: string | null; items: SectionItem[] };

export interface Section {
  id: string;
  title: string | null;
  /** Icon of the layout panel, an image URL, if the class sets one. */
  icon: string | null;
  columns: 1 | 2;
  display: 'fields' | 'tabs';
  items: SectionItem[];
  /** All field names in the section, nested blocks included. */
  fields: string[];
}

const isContainer = (n: LayoutNode) => n.kind !== 'field' && n.kind !== 'text';

function toItems(nodes: LayoutNode[]): SectionItem[] {
  const out: SectionItem[] = [];
  nodes.forEach((n) => {
    if (n.kind === 'field' && n.field) out.push({ kind: 'field', name: n.field });
    else if (n.kind === 'text' && n.html) out.push({ kind: 'text', html: n.html });
    else if (n.children?.length) {
      // tabs nested inside a section read better as stacked blocks
      if (n.kind === 'tabpanel' || (!n.title && n.kind !== 'fieldset')) out.push(...toItems(n.children));
      else out.push({ kind: 'block', title: n.title ?? null, icon: n.icon ?? null, items: toItems(n.children) });
    }
  });
  return out;
}

function fieldsOf(items: SectionItem[]): string[] {
  return items.flatMap((i) => (i.kind === 'field' ? [i.name] : i.kind === 'block' ? fieldsOf(i.items) : []));
}

/**
 * Turns a class layout into page sections: a single wrapping panel or tab panel is
 * skipped, so each tab of the classic editor becomes one section. Loose fields at
 * the top go into a leading section.
 */
export function buildSections(layout: LayoutNode[], overrides: DetailSectionConfig[] = [], fallbackTitle: string | null = null): Section[] {
  let nodes = layout;
  while (nodes.length === 1 && isContainer(nodes[0]) && nodes[0].children?.length && nodes[0].children.some(isContainer)) {
    nodes = nodes[0].children;
  }

  const raw: { id: string; title: string | null; icon?: string | null; nodes: LayoutNode[] }[] = [];
  let loose: LayoutNode[] = [];
  const flushLoose = () => {
    if (loose.length) raw.push({ id: raw.length ? `section-${raw.length}` : 'general', title: raw.length ? null : fallbackTitle, nodes: loose });
    loose = [];
  };
  nodes.forEach((n) => {
    if (isContainer(n) && n.children?.length) {
      flushLoose();
      raw.push({ id: n.name || `section-${raw.length}`, title: n.title ?? n.name ?? null, icon: n.icon, nodes: n.children });
    } else {
      loose.push(n);
    }
  });
  flushLoose();

  const byId = new Map(overrides.map((o) => [o.id, o]));
  const sections = raw
    .filter((r) => !byId.get(r.id)?.hidden)
    .map((r) => {
      const o = byId.get(r.id);
      const items = toItems(r.nodes);
      return {
        id: r.id,
        title: o?.title || r.title,
        icon: r.icon || null,
        columns: o?.columns ?? 2,
        display: o?.display ?? 'fields',
        items,
        fields: fieldsOf(items),
      } as Section;
    })
    .filter((s) => s.items.length > 0);

  // configured order first, the rest keep the layout order
  const order = overrides.map((o) => o.id);
  return sections.sort((a, b) => {
    const ia = order.indexOf(a.id);
    const ib = order.indexOf(b.id);
    return (ia < 0 ? order.length : ia) - (ib < 0 ? order.length : ib);
  });
}

/** Section ids and titles of a layout, for the settings page. */
export function listSections(layout: LayoutNode[]): { id: string; title: string | null }[] {
  return buildSections(layout).map(({ id, title }) => ({ id, title }));
}
