import type { ReactNode } from 'react';
import type { FieldSchema, ListingItem } from '../api/types';
import type { I18n } from '../i18n';

export interface CellProps {
  value: unknown;
  field: FieldSchema;
  i18n: I18n;
  row?: ListingItem;
}

export interface ViewProps {
  value: unknown;
  field: FieldSchema;
  i18n: I18n;
  className: string;
  locale: string;
}

export interface EditorProps extends ViewProps {
  id: string;
  onChange: (value: unknown) => void;
  invalid?: boolean;
}

/**
 * What the UI knows about a data type: a grid cell, a read-only view and an editor.
 * A type without view/editor falls back to the cell and to "open in classic admin".
 * Other bundles register their own types the same way (see the extension API).
 */
export interface FieldTypeUi {
  cell: (props: CellProps) => ReactNode;
  align?: 'left' | 'right' | 'center';
  view?: (props: ViewProps) => ReactNode;
  editor?: (props: EditorProps) => ReactNode;
  /** Field takes the full width of a section. */
  wide?: boolean | ((field: FieldSchema) => boolean);
  isEmpty?: (value: unknown) => boolean;
}

const types = new Map<string, FieldTypeUi>();
const renderers = new Map<string, FieldTypeUi>();

/** Registering an existing name again merges over it, so single slots can be replaced. */
export function registerFieldType(names: string | string[], ui: Partial<FieldTypeUi>): void {
  (Array.isArray(names) ? names : [names]).forEach((n) => types.set(n, { ...(types.get(n) ?? fallback), ...ui } as FieldTypeUi));
}

export function getFieldTypeUi(type: string): FieldTypeUi | undefined {
  return types.get(type);
}

/** Named presentation variants a grid column can ask for ("badge", "mono", ...). */
export function registerRenderer(name: string, ui: FieldTypeUi): void {
  renderers.set(name, ui);
}

const fallback: FieldTypeUi = {
  cell: ({ value, i18n }) => (isEmpty(value) ? <Empty i18n={i18n} /> : <span className="cell-text">{String(value)}</span>),
};

export function resolveFieldUi(field: FieldSchema, renderer?: string): FieldTypeUi {
  return (renderer && renderers.get(renderer)) || types.get(field.type) || fallback;
}

export function isEmpty(value: unknown): boolean {
  return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
}

export function Empty({ i18n }: { i18n: I18n }) {
  return <span className="cell-empty">{i18n.t('value.empty')}</span>;
}

export function optionLabel(field: FieldSchema, value: string): string {
  return field.config?.options?.find((o) => o.value === value)?.label ?? value;
}
