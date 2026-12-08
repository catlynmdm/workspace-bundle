import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useState } from 'react';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { FieldSchema, FilterConfig, FilterValue, FilterWidget } from '../api/types';
import { field, renderUi, stubApi } from '../test/render';
import { getFilterWidget } from './registry';
import './widgets';

const ctx = { className: 'Product', locale: 'en' };

/** Editor plus a readout of what it reports, the way FilterBar drives it. */
function mount(widget: FilterWidget, f: FieldSchema, initial: FilterValue = {}) {
  const onApply = vi.fn();
  const ui = getFilterWidget(widget)!;
  const filter: FilterConfig = { field: f.name, widget };
  function Host() {
    const [value, setValue] = useState<FilterValue>(initial);
    return (
      <>
        <ui.Editor field={f} filter={filter} value={value} onChange={setValue} onApply={(v) => onApply(v ?? value)} ctx={ctx} />
        <output data-testid="value">{JSON.stringify(value)}</output>
        <output data-testid="summary">
          <ui.Summary field={f} value={value} ctx={ctx} />
        </output>
      </>
    );
  }
  renderUi(<Host />);
  return { onApply, value: () => JSON.parse(screen.getByTestId('value').textContent!), summary: () => screen.getByTestId('summary').textContent };
}

describe('filter widgets', () => {
  it('registers every widget the server can ask for', () => {
    for (const w of ['text', 'range', 'select', 'multiselect', 'boolean', 'daterange', 'relation', 'presence', 'user']) {
      expect(getFilterWidget(w), w).toBeDefined();
    }
  });

  it('text: operator, value and Enter to apply', async () => {
    const user = userEvent.setup();
    const w = mount('text', field({ name: 'name', type: 'input' }));

    await user.type(screen.getByRole('textbox'), 'phone{Enter}');
    expect(w.value()).toEqual({ op: 'contains', value: 'phone' });
    expect(w.summary()).toBe('“phone”');
    expect(w.onApply).toHaveBeenCalledOnce();

    await user.selectOptions(screen.getByRole('combobox'), 'empty');
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    expect(w.summary()).toBe('Is empty');
  });

  it('range: min and max, cleared fields drop out', async () => {
    const user = userEvent.setup();
    const w = mount('range', field({ name: 'price', type: 'numeric' }));

    await user.type(screen.getByLabelText('Min'), '10');
    await user.type(screen.getByLabelText('Max'), '2500');
    expect(w.value()).toEqual({ min: '10', max: '2500' });
    expect(w.summary()).toBe('10 – 2,500');

    await user.clear(screen.getByLabelText('Max'));
    expect(w.value()).toEqual({ min: '10' });
    expect(w.summary()).toBe('≥ 10');
  });

  const colors = field({
    name: 'color',
    type: 'select',
    config: { options: [{ value: 'r', label: 'Red' }, { value: 'g', label: 'Green' }, { value: 'b', label: 'Blue' }] },
  });

  it('multiselect: toggles values and summarises long lists', async () => {
    const user = userEvent.setup();
    const w = mount('multiselect', colors);

    await user.click(screen.getByLabelText('Red'));
    await user.click(screen.getByLabelText('Blue'));
    await user.click(screen.getByLabelText('Green'));
    expect(w.value()).toEqual({ values: ['r', 'b', 'g'] });
    expect(w.summary()).toBe('Red, Blue +1');

    await user.click(screen.getByLabelText('Blue'));
    expect(w.value()).toEqual({ values: ['r', 'g'] });
  });

  it('select: picking an option applies at once', async () => {
    const user = userEvent.setup();
    const w = mount('select', colors);

    await user.click(screen.getByLabelText('Green'));
    expect(w.onApply).toHaveBeenCalledWith({ values: ['g'] });
  });

  it('boolean: tri-state with the field\'s own labels', async () => {
    const user = userEvent.setup();
    const w = mount('boolean', field({ name: 'fragile', type: 'checkbox', config: { labels: { yes: 'Fragile' } } }));

    expect(screen.getByRole('radio', { name: 'Any' })).toHaveAttribute('aria-checked', 'true');
    await user.click(screen.getByRole('radio', { name: 'Fragile' }));
    expect(w.onApply).toHaveBeenCalledWith({ is: 'yes' });
    await user.click(screen.getByRole('radio', { name: 'Not set' }));
    expect(w.onApply).toHaveBeenLastCalledWith({ is: 'empty' });
  });

  it('presence: has value / empty', async () => {
    const user = userEvent.setup();
    const w = mount('presence', field({ name: 'image', type: 'image' }), { is: 'no' });

    expect(w.summary()).toBe('Empty');
    await user.click(screen.getByRole('radio', { name: 'Has value' }));
    expect(w.onApply).toHaveBeenCalledWith({ is: 'yes' });
  });

  it('daterange: presets apply, typing a date clears the preset', async () => {
    const user = userEvent.setup();
    const w = mount('daterange', field({ name: 'launch', type: 'date' }), { preset: 'last7' });

    expect(w.summary()).toBe('Last 7 days');
    await user.click(screen.getByRole('button', { name: 'This year' }));
    expect(w.onApply).toHaveBeenCalledWith({ preset: 'thisYear' });

    await user.type(screen.getByLabelText('From'), '2026-03-01');
    expect(w.value()).toEqual({ from: '2026-03-01' });
    expect(w.summary()).toBe('≥ Mar 1, 2026');
  });

  describe('with the API', () => {
    beforeEach(() => {
      vi.stubGlobal('fetch', vi.fn(stubApi({
        '/app/api/v1/classes/Product/relation-options': { options: [
          { id: 5, label: 'Phones', path: '/Categories/Phones', depth: 2 },
          { id: 7, label: 'Tablets', path: '/Categories/Tablets', depth: 2 },
        ] },
        '/app/api/v1/users': { users: [{ id: 2, name: 'editor' }, { id: 3, name: 'admin' }] },
      })));
    });
    afterEach(() => vi.unstubAllGlobals());

    it('relation: loads options and keeps ids as numbers', async () => {
      const user = userEvent.setup();
      const w = mount('relation', field({ name: 'categories', type: 'manyToManyObjectRelation' }));

      await user.click(await screen.findByLabelText('Tablets'));
      expect(w.value()).toEqual({ values: [7] });
      await waitFor(() => expect(w.summary()).toBe('Tablets'));
      expect(vi.mocked(fetch).mock.calls.some(([url]) => String(url).includes('field=categories'))).toBe(true);
    });

    it('user: lists users by name', async () => {
      const user = userEvent.setup();
      const w = mount('user', field({ name: '@userModification', type: 'system.user' }));

      await user.click(await screen.findByLabelText('editor'));
      expect(w.value()).toEqual({ values: [2] });
      expect(w.summary()).toBe('editor');
    });
  });
});
