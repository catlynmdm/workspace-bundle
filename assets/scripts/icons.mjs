// Builds the Catlyn icon set: class, section and field-type icons for the workspace.
//
//   node scripts/icons.mjs
//
// Each icon is a line glyph on a 24-unit grid, drawn for Catlyn in the style of the workspace's
// menu icons, set on a tinted rounded tile. The colour says what kind of thing it is.
// Writes public/icons/<name>.svg, public/icons/icons.json, and a copy for the docs site.

import { mkdirSync, readdirSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

/** stroke and tile colour per tone */
const TONES = {
  blue: ['#1d4ed8', '#dbeafe'],
  cyan: ['#0e7490', '#cffafe'],
  teal: ['#0f766e', '#ccfbf1'],
  green: ['#15803d', '#dcfce7'],
  amber: ['#b45309', '#fef3c7'],
  rose: ['#be123c', '#ffe4e6'],
  violet: ['#6d28d9', '#ede9fe'],
  slate: ['#334155', '#e2e8f0'],
};

const circle = (cx, cy, r) => `M${cx} ${cy + r}a${r} ${r} 0 1 0 0-${2 * r} ${r} ${r} 0 0 0 0 ${2 * r}z`;
const dot = (x, y) => `M${x} ${y}h.01`;

/** name: [group, tone, label, path] */
const ICONS = {
  // things
  product: ['objects', 'blue', 'Product', 'M4 7.5 12 3.5l8 4v9l-8 4-8-4zM4 7.5l8 4 8-4M12 11.5v9'],
  category: ['objects', 'teal', 'Category', 'M4 4h6v5H4zM14 4h6v5h-6zM14 15h6v5h-6zM7 9v8.5h7M10 6.5h4'],
  variant: ['objects', 'violet', 'Variant', 'M12 4l8 4.5-8 4.5-8-4.5zM4 12.5l8 4.5 8-4.5M4 16.5l8 4.5 8-4.5'],
  brand: ['objects', 'amber', 'Brand', 'M12 3.5l2.5 5.2 5.7.8-4.1 4 1 5.7L12 16.5l-5.1 2.7 1-5.7-4.1-4 5.7-.8z'],
  device: ['objects', 'blue', 'Device', `M3 6h12v8H3zM1.5 17.5h15M17.5 8h4.5v11h-4.5z${dot(19.75, 16.5)}`],
  display: ['objects', 'blue', 'Display', 'M3 4h18v12H3zM8 20h8M12 16v4'],
  store: ['objects', 'blue', 'Store', 'M4 10.5V20h16v-9.5M3 4h18l-1 6.5H4zM9.5 20v-5.5h5V20'],
  cart: ['objects', 'blue', 'Cart', `M3 4h2.5l2.2 10.5h10.8L21 7H6.4${dot(9.5, 19.5)}${dot(17, 19.5)}`],
  customer: ['objects', 'violet', 'Customer', `${circle(12, 8, 4)}M4.5 21a7.5 7.5 0 0 1 15 0`],
  team: ['objects', 'violet', 'Team', `${circle(9, 7.5, 3.5)}M2.5 20a6.5 6.5 0 0 1 13 0M16 4.3a3.5 3.5 0 0 1 0 6.4M18.5 14a6.5 6.5 0 0 1 3 6`],
  supplier: ['objects', 'slate', 'Supplier', 'M3 20v-9.5l5 3v-3l5 3V5h8v15zM3 20h18M16.5 9h1.5M16.5 13h1.5'],
  warehouse: ['objects', 'amber', 'Warehouse', 'M3 9l9-5 9 5v11H3zM7 20v-7.5h10V20M7 16h10'],
  shipping: ['objects', 'amber', 'Shipping', `M2 6h12v10H2zM14 9.5h4l3 3.5v3h-7z${circle(6, 17.5, 2)}${circle(17, 17.5, 2)}`],
  folder: ['objects', 'amber', 'Folder', 'M3 6.5h6l2 2h10V19H3z'],
  document: ['objects', 'slate', 'Document', 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6'],
  catalogue: ['objects', 'teal', 'Catalogue', 'M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11'],
  print: ['objects', 'slate', 'Print', 'M7 9V3h10v6M17 17h3v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6h3M7 14h10v7H7z'],
  home: ['objects', 'blue', 'Home', 'M4 11l8-7 8 7v9h-5v-6H9v6H4z'],
  location: ['objects', 'rose', 'Location', `M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11z${circle(12, 10, 2.5)}`],
  leaf: ['objects', 'green', 'Sustainability', 'M5 19c0-8.5 5-13.5 15-15-1 10-6 15-15 15zM5 19l7.5-7.5'],
  // sections
  info: ['sections', 'blue', 'Information', `${circle(12, 12, 9)}M12 11v5${dot(12, 8)}`],
  description: ['sections', 'blue', 'Description', 'M4 5h16M4 9.5h16M4 14h16M4 18.5h10'],
  details: ['sections', 'slate', 'Details', `M9 6h11M9 12h11M9 18h11${dot(4.5, 6)}${dot(4.5, 12)}${dot(4.5, 18)}`],
  specs: ['sections', 'cyan', 'Specifications', 'M4 7h9M17 7h3M4 17h4M12 17h8M15 5v4M10 15v4'],
  price: ['sections', 'green', 'Price', 'M12 3c4.4 0 8 1.3 8 3s-3.6 3-8 3-8-1.3-8-3 3.6-3 8-3zM4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6'],
  tag: ['sections', 'rose', 'Tag', `M3.5 12.5 12 4h8v8l-8.5 8.5a1.4 1.4 0 0 1-2 0l-6-6a1.4 1.4 0 0 1 0-2z${dot(16, 8)}`],
  barcode: ['sections', 'slate', 'Barcode', 'M4 5v14M6.5 5v14M10 5v14M12.5 5v14M16 5v14M18.5 5v14M20.5 5v14'],
  media: ['sections', 'rose', 'Media', `M4 5h16v14H4zM4 15l4.5-4.5L13 15M12 14l2.5-2.5L20 17${dot(15.5, 8.5)}`],
  dimensions: ['sections', 'amber', 'Dimensions', 'M3 16.5 16.5 3 21 7.5 7.5 21zM7 12.5l2 2M10 9.5l2 2M13 6.5l2 2'],
  battery: ['sections', 'green', 'Battery', 'M3 8h15v8H3zM18 10.5h2.5v3H18zM6.5 11v2M9.5 11v2M12.5 11v2'],
  seo: ['sections', 'green', 'SEO', `${circle(11, 11, 7)}M20 20l-4-4M7.8 12.6l2-2 1.6 1.6 2.6-2.6`],
  channel: ['sections', 'cyan', 'Channel', `${circle(12, 12, 9)}M3 12h18M12 3c2.5 2.5 3.5 6 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-6-3.5-9s1-6.5 3.5-9z`],
  quality: ['sections', 'green', 'Quality', `${circle(12, 12, 9)}M8 12.2l2.8 2.8L16 9.5`],
  history: ['sections', 'slate', 'History', `${circle(12, 12, 9)}M12 7v5l3 2`],
  workflow: ['sections', 'violet', 'Workflow', `${circle(6, 5.5, 2.5)}${circle(18, 18.5, 2.5)}M6 8v2.5a3 3 0 0 0 3 3h6a3 3 0 0 1 3 3`],
  note: ['sections', 'amber', 'Notes', 'M4 5h16v11H10l-4.5 4v-4H4z'],
  checklist: ['sections', 'green', 'Checklist', 'M4 6.5l1.8 1.8L9 5M4 15.5l1.8 1.8L9 14M12 7h8M12 16h8'],
  chart: ['sections', 'blue', 'Chart', 'M4 4v16h16M8.5 16v-4M12.5 16V8M16.5 16v-6'],
  settings: ['sections', 'slate', 'Settings', `${circle(12, 12, 3)}M12 3v2.5M12 18.5V21M3 12h2.5M18.5 12H21M5.6 5.6l1.8 1.8M16.6 16.6l1.8 1.8M5.6 18.4l1.8-1.8M16.6 7.4l1.8-1.8`],
  // field types: text
  'text-field': ['fields', 'blue', 'Text', 'M5 7.5V5h14v2.5M12 5v14M9 19h6'],
  textarea: ['fields', 'blue', 'Text area', 'M4 6h16M4 10h16M4 14h16M4 18h9'],
  'rich-text': ['fields', 'blue', 'Rich text', 'M7 4.5h6a3.5 3.5 0 0 1 0 7H7zM7 11.5h7a4 4 0 0 1 0 8H7z'],
  email: ['fields', 'blue', 'Email', 'M3 5h18v14H3zM3 6l9 7 9-7'],
  // numbers
  number: ['fields', 'amber', 'Number', 'M9.5 4 7.5 20M16.5 4l-2 16M4.5 9h16M3.5 15h16'],
  quantity: ['fields', 'amber', 'Quantity', `${circle(12, 6, 2.5)}M7 8.5h10l3 11.5H4z`],
  slider: ['fields', 'amber', 'Slider', `M3 12h18${circle(9, 12, 2.5)}`],
  // dates
  calendar: ['fields', 'teal', 'Date', 'M4 6h16v14H4zM4 10h16M8 3v4.5M16 3v4.5'],
  time: ['fields', 'teal', 'Time', `${circle(12, 12, 9)}M12 7.5V12h4`],
  // choices
  checkbox: ['fields', 'green', 'Checkbox', 'M4 4h16v16H4zM8 12.2l2.8 2.8L16 9.5'],
  toggle: ['fields', 'green', 'Yes / no', `M8 7h8a5 5 0 0 1 0 10H8A5 5 0 0 1 8 7z${circle(16, 12, 2.5)}`],
  select: ['fields', 'violet', 'Select', 'M4 5h16v6H4zM14.5 7.5l1.5 1.5 1.5-1.5M4 15h11M4 19h7'],
  multiselect: ['fields', 'violet', 'Multiselect', 'M4 6.5l1.8 1.8L9 5M4 12.5l1.8 1.8L9 11M12 7h8M12 13h8M12 19h8M5.5 19h2'],
  // relations
  link: ['fields', 'cyan', 'Link', 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1'],
  relations: ['fields', 'green', 'Relations', `${circle(6, 12, 2.5)}${circle(18, 6, 2.5)}${circle(18, 18, 2.5)}M8.3 10.8l7.4-3.6M8.3 13.2l7.4 3.6`],
  // media
  image: ['fields', 'rose', 'Image', `M4 5h16v14H4zM4 15l4.5-4.5L13 15M12 14l2.5-2.5L20 17${dot(15.5, 8.5)}`],
  gallery: ['fields', 'rose', 'Gallery', 'M7.5 7.5H21V19H7.5zM4 16V4h13.5M7.5 16l3.5-3.5 3.5 3.5M13.5 15l2-2 5.5 5'],
  hotspot: ['fields', 'rose', 'Hotspot image', `M4 5h16v14H4z${circle(12, 12, 3)}M12 6.5V9M12 15v2.5M6.5 12H9M15 12h2.5`],
  video: ['fields', 'rose', 'Video', 'M3 6h12v12H3zM15 10.5l6-3.5v10l-6-3.5'],
  color: ['fields', 'rose', 'Colour', `M12 21a9 9 0 1 1 9-9c0 2-1.5 3-3.5 3H15a2 2 0 0 0-1.5 3.3A1.6 1.6 0 0 1 12 21z${dot(7.5, 11)}${dot(10, 7.5)}${dot(14.5, 7.5)}${dot(17, 11)}`],
  // structure
  language: ['fields', 'cyan', 'Localized', 'M4 5h9M8.5 3v2M6 5c.5 3.5 3 6.5 6 8M11 5c-.8 4.2-3.5 7.6-7 9.5M13 21l4-9 4 9M14.5 18h5'],
  block: ['fields', 'cyan', 'Block', 'M5 4h14v6.5H5zM5 13.5h14V20H5zM9 7.25h6M9 16.75h6'],
  collection: ['fields', 'cyan', 'Field collection', 'M12 3l9 5-9 5-9-5zM3 13l9 5 9-5'],
  brick: ['fields', 'cyan', 'Object brick', 'M4 9h4V7.5a2 2 0 1 1 4 0V9h4v4h-1.5a2 2 0 1 0 0 4H16v3H4z'],
  table: ['fields', 'cyan', 'Table', 'M3 5h18v14H3zM3 10h18M3 15h18M9 5v14'],
  formula: ['fields', 'cyan', 'Calculated', 'M14 4h-2a2 2 0 0 0-2 2v12a2 2 0 0 1-2 2H6M7 11h7M15.5 13.5l5 5M20.5 13.5l-5 5'],
  lock: ['fields', 'slate', 'Encrypted', 'M6 11h12v10H6zM8.5 11V7.5a3.5 3.5 0 0 1 7 0V11'],
  geo: ['fields', 'rose', 'Map', 'M3 6l6-2 6 2 6-2v14l-6 2-6-2-6 2zM9 4v14M15 6v14'],
  field: ['fields', 'slate', 'Field', 'M4 7h16v10H4zM8 12h8'],
  // layout
  panel: ['layout', 'slate', 'Panel', 'M4 4h16v16H4zM4 9h16'],
  tabs: ['layout', 'slate', 'Tabs', 'M3 8.5h18V20H3zM3 8.5V5h7v3.5M10 5h6v3.5'],
  fieldset: ['layout', 'slate', 'Fieldset', 'M8 6H4v14h16V6h-4'],
  region: ['layout', 'slate', 'Region', 'M4 4h16v16H4zM12 4v16M4 12h8'],
  accordion: ['layout', 'slate', 'Accordion', 'M4 4h16v4H4zM4 10h16v4H4zM4 16h16v4H4z'],
  columns: ['layout', 'slate', 'Columns', 'M3 6h7.5v12H3zM13.5 6H21v12h-7.5z'],
  frame: ['layout', 'slate', 'Frame', 'M4 5h16v14H4zM4 9h16M9.5 12.5l-2 2 2 2M14.5 12.5l2 2-2 2'],
  button: ['layout', 'slate', 'Button', 'M4 8h16v8H4zM9 12h6'],
};

const svg = (tone, path) => {
  const [stroke, tile] = TONES[tone];
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32"><rect width="32" height="32" rx="8" fill="${tile}"/><path d="${path}" transform="translate(4 4)" fill="none" stroke="${stroke}" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>\n`;
};

const here = fileURLToPath(new URL('.', import.meta.url));
const out = join(here, '../../public/icons');
const docs = join(here, '../../../../docs-site/static/img/icons');
for (const dir of [out, ...(existsSync(join(docs, '..')) ? [docs] : [])]) {
  rmSync(dir, { recursive: true, force: true });
  mkdirSync(dir, { recursive: true });
  for (const [name, [, tone, , path]] of Object.entries(ICONS)) writeFileSync(join(dir, `${name}.svg`), svg(tone, path));
  writeFileSync(join(dir, 'icons.json'), JSON.stringify(Object.entries(ICONS).map(([name, [group, tone, label]]) => ({ name, group, tone, label })), null, 1) + '\n');
}
console.log(`${Object.keys(ICONS).length} icons in ${out}`, readdirSync(out).length);
