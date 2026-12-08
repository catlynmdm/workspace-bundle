import { describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ClassSchema } from '../api/types';
import { field, renderUi } from '../test/render';
import { FilterBar } from './FilterBar';
import './inline';

const schema: ClassSchema = {
  class: { id: 'DEV', name: 'Device', title: 'Device', icon: null, hasLocalizedFields: true },
  locales: ['en', 'de'],
  fields: {
    name: field({ name: 'name', type: 'input', title: 'Name' }),
    brand: field({ name: 'brand', type: 'multiselect', title: 'Brand', filterWidgets: ['multiselect'], config: { options: [{ value: 'a', label: 'Arcwave' }, { value: 'v', label: 'Vexor' }] } }),
  },
  systemFields: { '@published': field({ name: '@published', type: 'system.published', title: 'Published', filterWidgets: ['boolean'] }) },
  filterFields: {
    'specs.Battery.capacity': field({ name: 'specs.Battery.capacity', type: 'numeric', title: 'Capacity', group: 'Specs › Battery', nested: true, filterWidgets: ['range'] }),
  },
  layout: [],
};

const ctx = { className: 'Device', locale: 'en' };

describe('FilterBar', () => {
  it('shows labelled fields, hides "more" ones behind a menu', () => {
    renderUi(
      <FilterBar
        schema={schema}
        filters={[{ field: 'name', widget: 'text' }, { field: 'brand', widget: 'multiselect' }, { field: '@published', widget: 'boolean', more: true }]}
        value={{}}
        onChange={vi.fn()}
        onClear={vi.fn()}
        ctx={ctx}
      />,
    );

    expect(screen.getByRole('searchbox', { name: 'Name' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Brand' })).toHaveTextContent('Any');
    expect(screen.queryByLabelText('Published')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /More filters/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Clear filters/ })).toBeDisabled();
  });

  it('labels nested fields with their item type and shows filters that came in by link', () => {
    renderUi(<FilterBar schema={schema} filters={[]} value={{ 'specs.Battery.capacity': { min: 4000 } }} onChange={vi.fn()} onClear={vi.fn()} ctx={ctx} />);

    expect(screen.getByRole('spinbutton', { name: 'Battery › Capacity Min' })).toHaveValue(4000);
  });

  it('pushes typed text after a pause and follows outside changes', async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();
    const { rerender } = renderUi(
      <FilterBar schema={schema} filters={[{ field: 'name', widget: 'text' }]} value={{}} onChange={onChange} onClear={vi.fn()} ctx={ctx} />,
    );

    await user.type(screen.getByRole('searchbox', { name: 'Name' }), 'tab');
    await waitFor(() => expect(onChange).toHaveBeenCalledWith('name', { op: 'contains', value: 'tab' }));
    expect(onChange).toHaveBeenCalledTimes(1);

    rerender(<FilterBar schema={schema} filters={[{ field: 'name', widget: 'text' }]} value={{}} onChange={onChange} onClear={vi.fn()} ctx={ctx} />);
    rerender(<FilterBar schema={schema} filters={[{ field: 'name', widget: 'text' }]} value={{ name: { value: 'x' } }} onChange={onChange} onClear={vi.fn()} ctx={ctx} />);
    expect(screen.getByRole('searchbox', { name: 'Name' })).toHaveValue('x');
  });

  it('sets a boolean from its select', async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();
    renderUi(<FilterBar schema={schema} filters={[{ field: '@published', widget: 'boolean' }]} value={{}} onChange={onChange} onClear={vi.fn()} ctx={ctx} />);

    await user.selectOptions(screen.getByRole('combobox', { name: 'Published' }), 'no');
    expect(onChange).toHaveBeenCalledWith('@published', { is: 'no' });
  });

  it('edits other widgets in a popover, removes one filter or clears all', async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();
    const onClear = vi.fn();
    const { rerender } = renderUi(
      <FilterBar schema={schema} filters={[{ field: 'brand', widget: 'multiselect' }]} value={{}} onChange={onChange} onClear={onClear} ctx={ctx} />,
    );

    await user.click(screen.getByRole('button', { name: 'Brand' }));
    await user.click(await screen.findByRole('checkbox', { name: 'Vexor' }));
    await user.click(screen.getByRole('button', { name: 'Done' }));
    expect(onChange).toHaveBeenCalledWith('brand', { values: ['v'] });

    rerender(<FilterBar schema={schema} filters={[{ field: 'brand', widget: 'multiselect' }]} value={{ brand: { values: ['v'] } }} onChange={onChange} onClear={onClear} ctx={ctx} />);
    expect(screen.getByRole('button', { name: 'Brand' })).toHaveTextContent('Vexor');
    await user.click(screen.getByRole('button', { name: 'Remove filter Brand' }));
    expect(onChange).toHaveBeenCalledWith('brand', undefined);
    await user.click(screen.getByRole('button', { name: /Clear filters/ }));
    expect(onClear).toHaveBeenCalled();
  });

});
