import { useEffect, useRef, useState } from 'react';
import type { FieldSchema } from '../api/types';
import { useI18n } from '../i18n';

/** Types simple enough to change right in the grid. */
export const INLINE_TYPES = ['input', 'numeric', 'slider', 'select', 'checkbox', 'booleanSelect', 'email'];

export function canEditInline(field: FieldSchema): boolean {
  return INLINE_TYPES.includes(field.type) && field.capabilities.editable && !field.noteditable && field.supported !== false;
}

interface Props {
  field: FieldSchema;
  value: unknown;
  label: string;
  onSave: (value: unknown) => Promise<void>;
  onCancel: () => void;
}

/** Enter or leaving the field saves, Escape cancels; a failed save keeps the editor open. */
export function InlineEditor({ field, value, label, onSave, onCancel }: Props) {
  const { t } = useI18n();
  const [draft, setDraft] = useState(() => toText(field, value));
  const [state, setState] = useState<{ busy: boolean; error: string | null }>({ busy: false, error: null });
  const ref = useRef<HTMLInputElement & HTMLSelectElement>(null);
  const done = useRef(false);

  useEffect(() => {
    ref.current?.focus();
    if (ref.current instanceof HTMLInputElement) ref.current.select();
  }, []);

  const save = async (text = draft) => {
    if (done.current || state.busy) return;
    if (text === toText(field, value)) {
      done.current = true;
      onCancel();
      return;
    }
    setState({ busy: true, error: null });
    try {
      await onSave(fromText(field, text));
      done.current = true;
    } catch (e) {
      setState({ busy: false, error: e instanceof Error ? e.message : String(e) });
    }
  };
  const keys = (e: React.KeyboardEvent) => {
    e.stopPropagation();
    if (e.key === 'Enter') void save();
    if (e.key === 'Escape') {
      done.current = true;
      onCancel();
    }
  };
  const common = {
    ref,
    className: `input input-sm cell-editor${state.error ? ' is-invalid' : ''}`,
    'aria-label': label,
    'aria-invalid': !!state.error,
    title: state.error ?? undefined,
    disabled: state.busy,
    onKeyDown: keys,
    onBlur: () => void save(),
    onClick: (e: React.MouseEvent) => e.stopPropagation(),
  };

  if (field.type === 'select' || field.type === 'checkbox' || field.type === 'booleanSelect') {
    const labels = field.config?.labels;
    const options =
      field.type === 'select'
        ? (field.config?.options ?? [])
        : [
            { value: '1', label: labels?.yes || t('value.yes') },
            { value: '0', label: labels?.no || t('value.no') },
          ];
    return (
      <select
        {...common}
        value={draft}
        onChange={(e) => {
          setDraft(e.target.value);
          void save(e.target.value);
        }}
      >
        {(field.type !== 'checkbox' || draft === '') && <option value="">—</option>}
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    );
  }
  const numeric = field.type === 'numeric' || field.type === 'slider';
  return (
    <input
      {...common}
      type={numeric ? 'number' : field.type === 'email' ? 'email' : 'text'}
      inputMode={numeric ? 'decimal' : undefined}
      maxLength={field.config?.maxLength ?? undefined}
      value={draft}
      onChange={(e) => setDraft(e.target.value)}
    />
  );
}

function toText(field: FieldSchema, value: unknown): string {
  if (value === null || value === undefined) return '';
  if (field.type === 'checkbox' || field.type === 'booleanSelect') return value ? '1' : '0';
  return String(value);
}

function fromText(field: FieldSchema, text: string): unknown {
  if (field.type === 'checkbox') return text === '1';
  if (field.type === 'booleanSelect') return text === '' ? null : text === '1';
  if (field.type === 'numeric' || field.type === 'slider') return text.trim() === '' ? null : Number(text);
  return text === '' ? null : text;
}
