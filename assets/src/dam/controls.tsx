import { useMemo, useState } from 'react';
import { useCreateTag, useTags } from './api';
import { DamIcon } from './icons';
import { useDamText } from './text';
import type { MetaField, MetaValue, Tag } from './types';

/** Chips of the chosen tags and a search box that finds, or creates, more. */
export function TagEditor({ value, onChange, disabled, label }: { value: Tag[]; onChange: (tags: Tag[]) => void; disabled?: boolean; label: string }) {
  const d = useDamText();
  const all = useTags(!disabled);
  const create = useCreateTag();
  const [q, setQ] = useState('');
  const taken = new Set(value.map((t) => t.id));
  const term = q.trim().toLowerCase();
  const matches = useMemo(
    () => (term ? (all.data?.tags ?? []).filter((t) => !taken.has(t.id) && t.path.toLowerCase().includes(term)).slice(0, 8) : []),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [all.data, term, value],
  );
  const exact = (all.data?.tags ?? []).some((t) => t.path.toLowerCase() === term);
  const add = (t: Tag) => {
    onChange([...value, t]);
    setQ('');
  };
  const canCreate = !!all.data?.canCreate && !!term && !exact;

  return (
    <div className="dam-tags">
      <ul className="dam-chips" aria-label={label}>
        {value.length === 0 && <li className="muted small">{d('detail.noTags')}</li>}
        {value.map((t) => (
          <li key={t.id} className="dam-chip" title={t.path}>
            <DamIcon name="tag" size={12} />
            {t.name}
            {!disabled && (
              <button type="button" aria-label={d('tagRemove', { name: t.path })} onClick={() => onChange(value.filter((x) => x.id !== t.id))}>
                <DamIcon name="x" size={12} />
              </button>
            )}
          </li>
        ))}
      </ul>
      {!disabled && (
        <div className="dam-tagfind">
          <input
            className="input"
            placeholder={d('tagFind')}
            aria-label={d('tagFind')}
            value={q}
            onChange={(e) => setQ(e.target.value)}
            onKeyDown={(e) => {
              if (e.key !== 'Enter') return;
              e.preventDefault();
              if (matches[0]) add(matches[0]);
              else if (canCreate) create.mutate(q.trim(), { onSuccess: add });
            }}
          />
          {(matches.length > 0 || canCreate || (term && !matches.length)) && (
            <ul className="dam-tagopts" role="listbox" aria-label={d('tagFind')}>
              {matches.map((t) => (
                <li key={t.id}>
                  <button type="button" role="option" aria-selected={false} onClick={() => add(t)}>{t.path}</button>
                </li>
              ))}
              {canCreate && (
                <li>
                  <button type="button" role="option" aria-selected={false} disabled={create.isPending} onClick={() => create.mutate(q.trim(), { onSuccess: add })}>
                    + {d('tagCreate', { name: q.trim() })}
                  </button>
                </li>
              )}
              {!matches.length && !canCreate && <li className="muted small">{d('tagNoMatch')}</li>}
            </ul>
          )}
          {create.error && <span className="form-error">{create.error.message}</span>}
        </div>
      )}
    </div>
  );
}

/** One metadata value, in the input that fits its type. */
export function MetaInput({ field, value, onChange, disabled, id }: { field: MetaField; value: MetaValue | undefined; onChange: (v: MetaValue) => void; disabled?: boolean; id: string }) {
  const off = disabled || !field.editable;
  switch (field.type) {
    case 'textarea':
      return <textarea id={id} className="input" rows={3} value={String(value ?? '')} disabled={off} onChange={(e) => onChange(e.target.value)} />;
    case 'checkbox':
      return <input id={id} type="checkbox" checked={!!value} disabled={off} onChange={(e) => onChange(e.target.checked)} />;
    case 'date':
      return <input id={id} type="date" className="input" value={String(value ?? '')} disabled={off} onChange={(e) => onChange(e.target.value)} />;
    case 'select':
      return (
        <select id={id} className="input" value={String(value ?? '')} disabled={off} onChange={(e) => onChange(e.target.value)}>
          <option value="">—</option>
          {field.options.map((o) => <option key={o} value={o}>{o}</option>)}
        </select>
      );
    case 'input':
      return <input id={id} className="input" value={String(value ?? '')} disabled={off} onChange={(e) => onChange(e.target.value)} />;
    default:
      // assets, objects and other references are shown, not edited here
      return <input id={id} className="input" value={value === null || value === undefined ? '' : String(value)} disabled readOnly />;
  }
}

/** The label of a metadata name: title → Title, alt → Alt text when the app knows it. */
export function metaLabel(name: string, known: Partial<Record<string, string>>): string {
  return known[name] ?? name.replace(/[_-]+/g, ' ').replace(/^./, (c) => c.toUpperCase());
}

/** Only what changed, as the API takes it: {name: {language: value}}. */
export function metaChanges(fields: MetaField[], edited: Record<string, Record<string, MetaValue>>): Record<string, Record<string, MetaValue>> {
  // empty, unchecked and missing all mean "no value"
  const norm = (x: MetaValue | undefined) => (x === undefined || x === null || x === false || x === '' ? null : x);
  const out: Record<string, Record<string, MetaValue>> = {};
  for (const f of fields) {
    for (const [lang, v] of Object.entries(edited[f.name] ?? {})) {
      if (norm(v) !== norm(f.values[lang])) (out[f.name] ??= {})[lang] = norm(v) ?? '';
    }
  }
  return out;
}
