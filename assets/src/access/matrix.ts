import type { AccessState, ElementType, WorkspaceRow } from './types';

// The module × action grid is a shortcut over the real rights: each cell stands for
// system permissions and/or rights on the top folder ("/"). The Workspaces tab edits
// rights per folder; the grid only reads and writes the "/" row.

export const ACTIONS = ['view', 'create', 'edit', 'delete', 'publish', 'export', 'config'] as const;
export type Action = (typeof ACTIONS)[number];

interface Cell {
  permissions?: string[];
  workspace?: { type: ElementType; flags: (keyof WorkspaceRow)[] };
}

export interface Module {
  id: string;
  icon: string;
  cells: Partial<Record<Action, Cell>>;
}

const ws = (type: ElementType, ...flags: (keyof WorkspaceRow)[]) => ({ workspace: { type, flags } });

export const MODULES: Module[] = [
  {
    id: 'objects',
    icon: 'class',
    cells: {
      view: { permissions: ['objects'], ...ws('object', 'list', 'view') },
      create: ws('object', 'create'),
      edit: ws('object', 'save', 'rename', 'properties', 'versions', 'settings'),
      delete: ws('object', 'delete'),
      publish: ws('object', 'publish', 'unpublish'),
      export: { permissions: ['catlyn_workspace_export'] },
      config: { permissions: ['classes', 'catlyn_workspace_configure_classes'] },
    },
  },
  {
    id: 'assets',
    icon: 'assets',
    cells: {
      view: { permissions: ['assets'], ...ws('asset', 'list', 'view') },
      create: ws('asset', 'create'),
      // assets have no separate save: "publish" is their edit right
      edit: ws('asset', 'publish', 'rename', 'properties', 'versions', 'settings'),
      delete: ws('asset', 'delete'),
      config: { permissions: ['asset_metadata', 'thumbnails'] },
    },
  },
  {
    id: 'documents',
    icon: 'external',
    cells: {
      view: { permissions: ['documents'], ...ws('document', 'list', 'view') },
      create: ws('document', 'create'),
      edit: ws('document', 'save', 'rename', 'properties', 'versions', 'settings'),
      delete: ws('document', 'delete'),
      publish: ws('document', 'publish', 'unpublish'),
      config: { permissions: ['document_types'] },
    },
  },
  {
    id: 'workspace',
    icon: 'dashboard',
    cells: {
      view: { permissions: ['catlyn_workspace_access'] },
      edit: { permissions: ['catlyn_workspace_bulk_edit'] },
      config: { permissions: ['catlyn_workspace_manage_shared_views'] },
    },
  },
  { id: 'classic', icon: 'external', cells: { view: { permissions: ['catlyn_classic_admin_access'] } } },
  { id: 'translations', icon: 'language', cells: { view: { permissions: ['translations'] } } },
  { id: 'users', icon: 'users', cells: { config: { permissions: ['users'] } } },
  { id: 'settings', icon: 'settings', cells: { config: { permissions: ['system_settings', 'website_settings'] } } },
];

export type CellState = 'on' | 'off' | 'partial' | 'na';

const root = (state: AccessState, type: ElementType) => state.workspaces[type].find((r) => r.path === '/');

/** Cells whose keys this install doesn't have (a bundle not installed) are left out. */
export function availableCells(module: Module, known: Set<string>): Action[] {
  return ACTIONS.filter((a) => {
    const cell = module.cells[a];
    return cell && (cell.permissions ?? []).every((p) => known.has(p));
  });
}

export function cellState(state: AccessState, module: Module, action: Action): CellState {
  const cell = module.cells[action];
  if (!cell) return 'na';
  const parts: boolean[] = (cell.permissions ?? []).map((p) => state.permissions.includes(p));
  if (cell.workspace) {
    const row = root(state, cell.workspace.type);
    parts.push(...cell.workspace.flags.map((f) => !!row?.[f]));
  }
  if (parts.every(Boolean)) return 'on';
  return parts.some(Boolean) ? 'partial' : 'off';
}

function emptyRow(type: ElementType): WorkspaceRow {
  const row: WorkspaceRow = {
    path: '/', list: false, view: false, publish: false, delete: false, rename: false,
    create: false, settings: false, versions: false, properties: false,
  };
  if (type !== 'asset') Object.assign(row, { save: false, unpublish: false });
  if (type === 'object') Object.assign(row, { lView: [], lEdit: [], layouts: [] });
  return row;
}

function setCell(state: AccessState, cell: Cell, on: boolean): AccessState {
  let permissions = state.permissions;
  for (const p of cell.permissions ?? []) {
    permissions = on ? (permissions.includes(p) ? permissions : [...permissions, p]) : permissions.filter((k) => k !== p);
  }
  let workspaces = state.workspaces;
  if (cell.workspace) {
    const { type, flags } = cell.workspace;
    const current = root(state, type);
    if (current || on) {
      const row = { ...(current ?? emptyRow(type)) };
      for (const f of flags) (row as Record<string, unknown>)[f] = on;
      const others = state.workspaces[type].filter((r) => r.path !== '/');
      workspaces = { ...workspaces, [type]: [row, ...others] };
    }
  }
  return { ...state, permissions: [...permissions].sort(), workspaces };
}

/** Granting an action also grants View; taking View away clears the whole row. */
export function toggleCell(state: AccessState, module: Module, action: Action, on: boolean): AccessState {
  const cell = module.cells[action];
  if (!cell) return state;
  if (!on && action === 'view') {
    return ACTIONS.reduce((s, a) => (module.cells[a] ? setCell(s, module.cells[a]!, false) : s), state);
  }
  let next = setCell(state, cell, on);
  if (on && action !== 'view' && module.cells.view) next = setCell(next, module.cells.view, true);
  return next;
}

export function toggleRow(state: AccessState, module: Module, on: boolean, known: Set<string>): AccessState {
  return availableCells(module, known).reduce((s, a) => setCell(s, module.cells[a]!, on), state);
}

export function rowCount(state: AccessState, module: Module, known: Set<string>): [number, number] {
  const cells = availableCells(module, known);
  return [cells.filter((a) => cellState(state, module, a) === 'on').length, cells.length];
}

export function emptyState(): AccessState {
  return {
    permissions: [],
    workspaces: { object: [], asset: [], document: [] },
    classes: [],
    docTypes: [],
    perspectives: [],
    translationLanguages: { view: [], edit: [] },
  };
}
