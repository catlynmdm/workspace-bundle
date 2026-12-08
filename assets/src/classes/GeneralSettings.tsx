import { Glyph } from '../access/ui';
import { useEditorTypes } from './api';
import { IconPicker } from './IconPicker';
import { useClassText, type ClassKey } from './text';
import type { ClassDocument } from './types';

const TEXT: (keyof ClassDocument & string)[] = ['title', 'group', 'description'];
const CODE = ['parentClass', 'implementsInterfaces', 'useTraits', 'listingParentClass', 'listingUseTraits', 'linkGeneratorReference', 'previewGeneratorReference'];
const FLAGS = ['allowInherit', 'allowVariants', 'showVariants', 'showFieldLookup', 'enableGridLocking', 'showAppLoggerTab', 'encryption'];
const SYSTEM = ['id', 'key', 'path', 'published', 'modificationDate', 'creationDate'];

interface Index {
  index_key: string;
  index_type: 'query' | 'localized_query';
  index_columns: string[];
}

export function GeneralSettings({ doc, errors, disabled, compact, onChange }: { doc: ClassDocument; errors: Record<string, string>; disabled: boolean; compact?: boolean; onChange: (patch: Partial<ClassDocument>) => void }) {
  const { c } = useClassText();
  const value = (k: string) => (doc[k] == null ? '' : String(doc[k]));
  const visibility = (doc.propertyVisibility ?? { grid: {}, search: {} }) as Record<'grid' | 'search', Record<string, boolean>>;
  const indices = (Array.isArray(doc.compositeIndices) ? doc.compositeIndices : []) as Index[];
  const setIndices = (next: Index[]) => onChange({ compositeIndices: next });
  // table encryption needs a key on the database server; keep the switch for a class that already uses it
  const canEncrypt = !!useEditorTypes().data?.encryption || !!doc.encryption;
  const flags = canEncrypt ? FLAGS : FLAGS.filter((k) => k !== 'encryption');

  return (
    <div className={`ce-general${compact ? ' is-compact' : ''}`}>
      <fieldset className="ce-group">
        <legend>{c('general.identity')}</legend>
        <div className="ce-grid2">
          <label className="field">
            <span>{c('create.name')}</span>
            <input className="input mono" value={doc.name} disabled={disabled} aria-invalid={!!errors.name} onChange={(e) => onChange({ name: e.target.value })} />
            <small className="muted">{c('create.nameHint')}</small>
            {errors.name && <span className="form-error">{errors.name}</span>}
          </label>
          {TEXT.map((k) => (
            <label key={k} className="field">
              <span>{k === 'title' ? c('create.label') : c(`general.${k}` as ClassKey)}</span>
              {k === 'description'
                ? <textarea className="input" rows={2} value={value(k)} disabled={disabled} onChange={(e) => onChange({ [k]: e.target.value })} />
                : <input className="input" value={value(k)} disabled={disabled} onChange={(e) => onChange({ [k]: e.target.value })} />}
            </label>
          ))}
          <div className="field">
            <label htmlFor="class-icon">{c('general.icon')}</label>
            <IconPicker id="class-icon" value={doc.icon ? String(doc.icon) : null} disabled={disabled} onChange={(v) => onChange({ icon: v })} />
            <small className="muted">{c('general.iconHint')}</small>
          </div>
        </div>
      </fieldset>

      <fieldset className="ce-group">
        <legend>{c('general.behaviour')}</legend>
        <div className="ce-flags">
          {flags.map((k) => (
            <label key={k} className="check">
              <input type="checkbox" checked={!!doc[k]} disabled={disabled} aria-invalid={!!errors[k]} onChange={(e) => onChange({ [k]: e.target.checked })} />
              {c(`general.${k}` as ClassKey)}
            </label>
          ))}
        </div>
        {!canEncrypt && <p className="muted small">{c('general.encryptionOff')}</p>}
        {errors.encryption && <p className="form-error">{errors.encryption}</p>}
      </fieldset>

      <fieldset className="ce-group">
        <legend>{c('general.code')}</legend>
        <div className="ce-grid2">
          {CODE.map((k) => (
            <label key={k} className="field">
              <span>{c(`general.${k}` as ClassKey)}</span>
              <input className="input mono" value={value(k)} disabled={disabled} aria-invalid={!!errors[k]} onChange={(e) => onChange({ [k]: e.target.value })} />
              {errors[k] && <span className="form-error">{errors[k]}</span>}
            </label>
          ))}
        </div>
      </fieldset>

      <fieldset className="ce-group">
        <legend>{c('general.visibility')}</legend>
        <p className="muted small">{c('general.visibilityHint')}</p>
        <table className="ce-options">
          <thead><tr><th /><th scope="col">{c('general.grid')}</th><th scope="col">{c('general.search')}</th></tr></thead>
          <tbody>
            {SYSTEM.map((k) => (
              <tr key={k}>
                <th scope="row" className="mono">{k}</th>
                {(['grid', 'search'] as const).map((where) => (
                  <td key={where}>
                    <input type="checkbox" aria-label={`${k}: ${c(`general.${where}`)}`} checked={!!visibility[where]?.[k]} disabled={disabled}
                      onChange={(e) => onChange({ propertyVisibility: { ...visibility, [where]: { ...(visibility[where] ?? {}), [k]: e.target.checked } } })} />
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </fieldset>

      <fieldset className="ce-group">
        <legend>{c('general.indices')}</legend>
        {indices.map((ix, i) => (
          <div key={i} className="ce-index">
            <label className="field">
              <span>{c('general.indexKey')}</span>
              <input className="input mono" value={ix.index_key} disabled={disabled} onChange={(e) => setIndices(indices.map((x, j) => (j === i ? { ...x, index_key: e.target.value } : x)))} />
            </label>
            <label className="field">
              <span>{c('general.indexType')}</span>
              <select className="input" value={ix.index_type} disabled={disabled} onChange={(e) => setIndices(indices.map((x, j) => (j === i ? { ...x, index_type: e.target.value as Index['index_type'] } : x)))}>
                <option value="query">{c('general.query')}</option>
                <option value="localized_query">{c('general.localizedQuery')}</option>
              </select>
            </label>
            <label className="field grow">
              <span>{c('general.indexColumns')}</span>
              <input className="input mono" value={(ix.index_columns ?? []).join(', ')} disabled={disabled}
                onChange={(e) => setIndices(indices.map((x, j) => (j === i ? { ...x, index_columns: e.target.value.split(',').map((s) => s.trim()).filter(Boolean) } : x)))} />
            </label>
            <button type="button" className="icon-btn icon-danger" aria-label={c('general.removeIndex', { key: ix.index_key || String(i + 1) })} disabled={disabled}
              onClick={() => setIndices(indices.filter((_, j) => j !== i))}><Glyph name="bin" size={14} /></button>
          </div>
        ))}
        <button type="button" className="btn btn-sm" disabled={disabled} onClick={() => setIndices([...indices, { index_key: '', index_type: 'query', index_columns: [] }])}>
          <Glyph name="plus" size={14} /> {c('general.addIndex')}
        </button>
      </fieldset>
    </div>
  );
}
