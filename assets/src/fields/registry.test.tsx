import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { createI18n } from '../i18n';
import { field } from '../test/render';
import { getFieldTypeUi, isEmpty, registerFieldType, registerRenderer, resolveFieldUi } from './registry';
import './types';

const i18n = createI18n('en');
const cell = (type: string, value: unknown, extra = {}) => {
  const f = field({ name: 'f', type, ...extra });
  render(<>{resolveFieldUi(f).cell({ value, field: f, i18n })}</>);
};

describe('field type registry', () => {
  it('has a cell for every built-in server type', () => {
    for (const type of ['input', 'textarea', 'wysiwyg', 'numeric', 'slider', 'select', 'country', 'multiselect', 'checkbox', 'booleanSelect', 'date', 'datetime', 'image', 'quantityValue', 'manyToOneRelation', 'manyToManyObjectRelation']) {
      expect(getFieldTypeUi(type), type).toBeDefined();
    }
  });

  it('falls back to plain text for unknown types', () => {
    cell('somethingCustom', 'raw value');
    expect(screen.getByText('raw value')).toBeInTheDocument();
  });

  it('merges a re-registration over the existing entry', () => {
    registerFieldType('vitestType', { cell: () => <b>first</b>, align: 'right' });
    registerFieldType('vitestType', { cell: () => <b>second</b> });

    expect(getFieldTypeUi('vitestType')?.align).toBe('right');
    cell('vitestType', 'x');
    expect(screen.getByText('second')).toBeInTheDocument();
  });

  it('lets a column renderer win over the type', () => {
    registerRenderer('vitestShout', { cell: ({ value }) => <span>{String(value).toUpperCase()}</span> });
    const f = field({ name: 'f', type: 'input' });
    render(<>{resolveFieldUi(f, 'vitestShout').cell({ value: 'quiet', field: f, i18n })}</>);

    expect(screen.getByText('QUIET')).toBeInTheDocument();
  });

  it('treats null, empty strings and empty lists as empty', () => {
    expect([null, undefined, '', []].every(isEmpty)).toBe(true);
    expect([0, false, 'x', ['a']].some(isEmpty)).toBe(false);
  });
});

describe('built-in cells', () => {
  it('formats numbers with the configured precision', () => {
    cell('numeric', '1234.5', { config: { decimalPrecision: 2 } });
    expect(screen.getByText('1,234.50')).toBeInTheDocument();
  });

  it('shows option labels for selects and multiselects', () => {
    const options = [{ value: 'r', label: 'Red' }, { value: 'b', label: 'Blue' }];
    cell('select', 'r', { config: { options } });
    cell('multiselect', ['r', 'b', 'gone'], { config: { options } });

    expect(screen.getAllByText('Red')).toHaveLength(2);
    expect(screen.getByText('Blue')).toBeInTheDocument();
    // values without an option still show
    expect(screen.getByText('gone')).toBeInTheDocument();
  });

  it('uses custom yes/no labels for booleans', () => {
    cell('booleanSelect', false, { config: { labels: { no: 'Nope' } } });
    expect(screen.getByText('Nope')).toBeInTheDocument();
  });

  it('marks empty values', () => {
    cell('input', '');
    expect(screen.getByText(i18n.t('value.empty'))).toBeInTheDocument();
  });
});
