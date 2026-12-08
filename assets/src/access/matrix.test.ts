import { describe, expect, it } from 'vitest';
import { MODULES, availableCells, cellState, emptyState, rowCount, toggleCell, toggleRow } from './matrix';

const objects = MODULES.find((m) => m.id === 'objects')!;
const users = MODULES.find((m) => m.id === 'users')!;
const known = new Set(['objects', 'classes', 'catlyn_workspace_export', 'catlyn_workspace_configure_classes', 'users']);

describe('permission matrix', () => {
  it('maps a workspace action to the top folder row', () => {
    const s = toggleCell(emptyState(), objects, 'edit', true);
    const root = s.workspaces.object.find((r) => r.path === '/')!;
    expect(root.save).toBe(true);
    expect(root.rename).toBe(true);
    expect(cellState(s, objects, 'edit')).toBe('on');
  });

  it('granting an action also grants view', () => {
    const s = toggleCell(emptyState(), objects, 'delete', true);
    expect(cellState(s, objects, 'view')).toBe('on');
    expect(s.permissions).toContain('objects');
    expect(s.workspaces.object[0]).toMatchObject({ list: true, view: true, delete: true });
  });

  it('removing view clears the row', () => {
    let s = toggleCell(emptyState(), objects, 'edit', true);
    s = toggleCell(s, objects, 'export', true);
    s = toggleCell(s, objects, 'view', false);
    expect(s.permissions).toEqual([]);
    expect(Object.entries(s.workspaces.object[0]).filter(([k, v]) => k !== 'path' && v === true)).toEqual([]);
  });

  it('shows partial when only some of a cell is granted', () => {
    const s = { ...emptyState(), permissions: ['classes'] };
    expect(cellState(s, objects, 'config')).toBe('partial');
  });

  it('keeps rows for other folders', () => {
    const base = emptyState();
    base.workspaces.object = [{ ...toggleCell(emptyState(), objects, 'view', true).workspaces.object[0], path: '/Products' }];
    const s = toggleCell(base, objects, 'create', true);
    expect(s.workspaces.object.map((r) => r.path).sort()).toEqual(['/', '/Products']);
  });

  it('modules without workspace rights only touch permissions', () => {
    const s = toggleCell(emptyState(), users, 'config', true);
    expect(s.permissions).toEqual(['users']);
    expect(s.workspaces.object).toEqual([]);
  });

  it('leaves out cells whose permission this install does not have', () => {
    expect(availableCells(objects, known)).toEqual(['view', 'create', 'edit', 'delete', 'publish', 'export', 'config']);
    expect(availableCells(objects, new Set(['objects']))).toEqual(['view', 'create', 'edit', 'delete', 'publish']);
  });

  it('toggles and counts a whole row', () => {
    const s = toggleRow(emptyState(), objects, true, known);
    expect(rowCount(s, objects, known)).toEqual([7, 7]);
    expect(rowCount(toggleRow(s, objects, false, known), objects, known)).toEqual([0, 7]);
  });
});
