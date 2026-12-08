import { useEffect, useState } from 'react';
import { Glyph } from '../access/ui';
import { useEditorTypes, type Choice } from './api';
import { IconPicker } from './IconPicker';
import { useSelectOptionSets } from './selectOptions';
import { useClassText, type ClassKey } from './text';
import type { EditNode, TypeInfo } from './types';

/** Keys the editor handles itself or that Catlyn sets. */
const HIDDEN = new Set(['datatype', 'fieldtype', 'children', 'childs', 'relationType', 'blockedVarsForExport', '_id', '_origin', 'phpdocType']);
const FLAGS = ['mandatory', 'noteditable', 'invisible', 'visibleGridView', 'visibleSearch', 'index', 'unique'];
const NUMBERS = ['width', 'height', 'labelWidth', 'columnLength', 'minValue', 'maxValue', 'decimalPrecision', 'decimalSize', 'maxItems'];
const TEXTS = ['title', 'tooltip', 'defaultValue', 'regex', 'style'];
const RELATION = ['classes', 'objectsAllowed', 'assetsAllowed', 'documentsAllowed', 'assetTypes', 'documentTypes'];
const OPTIONS = ['options', 'optionsProviderClass', 'optionsProviderType', 'optionsProviderData'];
const PICKED = ['validUnits', 'defaultUnit', 'allowedTypes', 'allowedClassId'];

interface Props {
  node: EditNode;
  type: TypeInfo | undefined;
  classes: { id: string; name: string }[];
  errors: Record<string, string>;
  path: string;
  disabled: boolean;
  onChange: (patch: Record<string, unknown>) => void;
  /** In a custom layout a field keeps its class definition; only these settings change. */
  overridesOnly?: boolean;
  /** The name is set once, e.g. for classification store keys. */
  fixedName?: boolean;
}

const OVERRIDES = new Set(['title', 'tooltip', 'noteditable', 'invisible', 'width', 'height', 'labelWidth', 'labelAlign', 'style']);
/** How a field looks: a custom layout may set these even where the class leaves them out. */
const LOOKS = new Set(['labelWidth', 'labelAlign', 'style']);

export function NodeSettings({ node, type, classes, errors, path, disabled, onChange, overridesOnly, fixedName }: Props) {
  const { c, typeName, setting } = useClassText();
  const has = (key: string) => (!overridesOnly || OVERRIDES.has(key)) && ((overridesOnly && LOOKS.has(key)) || key in node || (type ? key in type.defaults : false));
  const err = (key: string) => errors[`${path}.${key}`];
  const isData = node.datatype === 'data';
  const handled = new Set([...HIDDEN, 'name', ...FLAGS, ...NUMBERS, ...TEXTS, 'labelAlign', ...RELATION, ...OPTIONS, ...(overridesOnly ? [] : PICKED), 'html', 'icon']);
  const rest = overridesOnly ? [] : Object.keys({ ...(type?.defaults ?? {}), ...node }).filter((k) => !handled.has(k) && !k.startsWith('_')).sort();
  const id = (key: string) => `ns-${node._id}-${key}`;

  return (
    <div className="ce-settings stack">
      <div className="ce-settings-head">
        <span className="tag">{typeName(node.fieldtype)}</span>
        <code className="muted small">{node.fieldtype}</code>
      </div>

      <label className="field" htmlFor={id('name')}>
        <span>{c('settings.name')}</span>
        <input id={id('name')} className="input mono" value={String(node.name ?? '')} disabled={disabled || overridesOnly || fixedName || node.fieldtype === 'localizedfields'}
          aria-invalid={!!err('name')} onChange={(e) => onChange({ name: e.target.value })} />
        {isData && <small className="muted">{overridesOnly ? c('layouts.overridesHint') : c('settings.nameHint')}</small>}
        {err('name') && <span className="form-error">{err('name')}</span>}
        {node._origin && node.name !== node._origin && <span className="notice ce-warn" role="status">{c('settings.renameWarning', { origin: node._origin })}</span>}
      </label>
      {err('fieldtype') && <p className="form-error">{err('fieldtype')}</p>}

      {TEXTS.filter(has).map((key) => (
        <label key={key} className="field" htmlFor={id(key)}>
          <span>{setting(key)}</span>
          <input id={id(key)} className={`input${key === 'regex' ? ' mono' : ''}`} value={node[key] == null ? '' : String(node[key])} disabled={disabled}
            aria-invalid={!!err(key)} onChange={(e) => onChange({ [key]: e.target.value === '' && key !== 'regex' ? null : e.target.value })} />
          {err(key) && <span className="form-error">{err(key)}</span>}
        </label>
      ))}

      {has('labelAlign') && (
        <label className="field" htmlFor={id('labelAlign')}>
          <span>{setting('labelAlign')}</span>
          <select id={id('labelAlign')} className="input" value={node.labelAlign == null ? '' : String(node.labelAlign)} disabled={disabled} onChange={(e) => onChange({ labelAlign: e.target.value || null })}>
            <option value="">{c('settings.labelAlignDefault')}</option>
            <option value="left">{c('settings.labelAlignLeft')}</option>
            <option value="top">{c('settings.labelAlignTop')}</option>
          </select>
        </label>
      )}

      {!isData && has('icon') && (
        <div className="field">
          <label htmlFor={id('icon')}>{setting('icon')}</label>
          <IconPicker id={id('icon')} value={typeof node.icon === 'string' && node.icon ? node.icon : null} disabled={disabled} onChange={(v) => onChange({ icon: v })} />
        </div>
      )}

      {node.fieldtype === 'text' && (
        <label className="field" htmlFor={id('html')}>
          <span>{c('settings.html')}</span>
          <textarea id={id('html')} className="input" rows={4} value={String(node.html ?? '')} disabled={disabled} onChange={(e) => onChange({ html: e.target.value })} />
        </label>
      )}

      {FLAGS.some(has) && (
        <fieldset className="ce-group">
          <legend>{c('settings.flags')}</legend>
          <div className="ce-flags">
            {FLAGS.filter(has).map((key) => (
              <label key={key} className="check">
                <input type="checkbox" checked={!!node[key]} disabled={disabled} onChange={(e) => onChange({ [key]: e.target.checked })} />
                {setting(key)}
              </label>
            ))}
          </div>
        </fieldset>
      )}

      {NUMBERS.some(has) && (
        <fieldset className="ce-group">
          <legend>{c('settings.size')}</legend>
          <div className="ce-grid2">
            {NUMBERS.filter(has).map((key) => (
              <label key={key} className="field" htmlFor={id(key)}>
                <span>{setting(key)}</span>
                <input id={id(key)} className="input" inputMode="decimal" value={node[key] == null ? '' : String(node[key])} disabled={disabled}
                  aria-invalid={!!err(key)} onChange={(e) => onChange({ [key]: toNumber(e.target.value) })} />
                {err(key) && <span className="form-error">{err(key)}</span>}
              </label>
            ))}
          </div>
        </fieldset>
      )}

      {has('options') && <OptionsEditor node={node} disabled={disabled} errors={errors} path={path} onChange={onChange} />}
      {!overridesOnly && PICKED.some(has) && <PickedSettings node={node} has={has} classes={classes} disabled={disabled} onChange={onChange} errors={errors} path={path} />}
      {RELATION.some(has) && <RelationEditor node={node} has={has} classes={classes} disabled={disabled} onChange={onChange} />}

      {rest.length > 0 && (
        <details className="ce-group ce-more">
          <summary>{c('settings.other')} <span className="muted small">({rest.length})</span></summary>
          <div className="stack">
            {rest.map((key) => (
              <GenericSetting key={key} id={id(key)} label={setting(key)} value={node[key] ?? type?.defaults[key] ?? null}
                sample={type?.defaults[key]} error={err(key)} disabled={disabled} onChange={(v) => onChange({ [key]: v })} />
            ))}
          </div>
        </details>
      )}
    </div>
  );
}

const toNumber = (value: string) => (value.trim() === '' ? null : Number.isNaN(Number(value)) ? value : Number(value));

type Source = 'fixed' | 'select' | 'class';

function OptionsEditor({ node, disabled, errors, path, onChange }: { node: EditNode; disabled: boolean; errors: Record<string, string>; path: string; onChange: Props['onChange'] }) {
  const { c } = useClassText();
  const options = Array.isArray(node.options) ? (node.options as { key: string; value: string }[]) : [];
  const set = (next: { key: string; value: string }[]) => onChange({ options: next });
  const provider = typeof node.optionsProviderClass === 'string' ? node.optionsProviderClass : '';
  const data = typeof node.optionsProviderData === 'string' ? node.optionsProviderData : '';
  const [source, setSource] = useState<Source>(node.optionsProviderType === 'select_options' ? 'select' : provider ? 'class' : 'fixed');
  const sets = useSelectOptionSets(source === 'select');
  const choose = (next: Source) => {
    setSource(next);
    if (next !== source) onChange({ optionsProviderType: null, optionsProviderClass: null, optionsProviderData: null });
  };
  const pickSet = (enumName: string) =>
    onChange(enumName
      ? { optionsProviderType: 'select_options', optionsProviderClass: sets.data?.provider ?? null, optionsProviderData: enumName }
      : { optionsProviderType: null, optionsProviderClass: null, optionsProviderData: null });
  const setError = errors[`${path}.optionsProviderData`];
  return (
    <fieldset className="ce-group">
      <legend>{c('settings.options')}</legend>
      <label className="field">
        <span>{c('settings.optionsSource')}</span>
        <select className="input" value={source} disabled={disabled} onChange={(e) => choose(e.target.value as Source)}>
          <option value="fixed">{c('settings.source.fixed')}</option>
          <option value="select">{c('settings.source.select')}</option>
          <option value="class">{c('settings.source.class')}</option>
        </select>
      </label>
      {source === 'fixed' && (
        <>
          <table className="ce-options">
            <thead>
              <tr><th scope="col">{c('settings.optionKey')}</th><th scope="col">{c('settings.optionValue')}</th><th /></tr>
            </thead>
            <tbody>
              {options.map((o, i) => (
                <tr key={i} className={errors[`${path}.options.${i}`] ? 'has-error' : undefined}>
                  <td><input className="input input-sm" aria-label={`${c('settings.optionKey')} ${i + 1}`} value={o.key ?? ''} disabled={disabled}
                    onChange={(e) => set(options.map((x, j) => (j === i ? { ...x, key: e.target.value } : x)))} /></td>
                  <td><input className="input input-sm mono" aria-label={`${c('settings.optionValue')} ${i + 1}`} value={o.value ?? ''} disabled={disabled}
                    onChange={(e) => set(options.map((x, j) => (j === i ? { ...x, value: e.target.value } : x)))} /></td>
                  <td>
                    <button type="button" className="icon-btn icon-danger" aria-label={c('settings.removeOption', { n: i + 1 })} disabled={disabled}
                      onClick={() => set(options.filter((_, j) => j !== i))}><Glyph name="bin" size={14} /></button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {Object.entries(errors).filter(([k]) => k.startsWith(`${path}.options.`)).map(([k, v]) => <p key={k} className="form-error">{v}</p>)}
          <button type="button" className="btn btn-sm" disabled={disabled} onClick={() => set([...options, { key: '', value: '' }])}>
            <Glyph name="plus" size={14} /> {c('settings.addOption')}
          </button>
        </>
      )}
      {source === 'select' && (
        <label className="field">
          <span>{c('settings.source.select')}</span>
          <select className="input mono" value={data} disabled={disabled || !sets.data} aria-invalid={!!setError} onChange={(e) => pickSet(e.target.value)}>
            <option value="">{c('settings.chooseSet')}</option>
            {data && !sets.data?.selectOptions.some((x) => x.enumName === data) && <option value={data}>{data}</option>}
            {(sets.data?.selectOptions ?? []).map((x) => <option key={x.id} value={x.enumName}>{x.id}{x.group ? ` · ${x.group}` : ''}</option>)}
          </select>
          {setError && <span className="form-error">{setError}</span>}
        </label>
      )}
      {source === 'class' && (
        <label className="field">
          <span>{c('settings.optionsProvider')}</span>
          <input className="input mono" value={provider} disabled={disabled} placeholder="App\\OptionsProvider\\…"
            onChange={(e) => onChange({ optionsProviderClass: e.target.value || null, optionsProviderType: e.target.value ? 'class' : null })} />
          <small className="muted">{c('settings.optionsProviderHint')}</small>
        </label>
      )}
    </fieldset>
  );
}

/** Settings whose values name other things: units, collections, bricks, a class. */
function PickedSettings({ node, has, classes, disabled, onChange, errors, path }: { node: EditNode; has: (k: string) => boolean; classes: { id: string; name: string }[]; disabled: boolean; onChange: Props['onChange']; errors: Record<string, string>; path: string }) {
  const { c } = useClassText();
  const choices = useEditorTypes().data?.choices;
  const list = (k: string) => (Array.isArray(node[k]) ? (node[k] as unknown[]).map(String) : []);
  const chips = (k: string, all: Choice[], label: ClassKey, empty: ClassKey) => {
    const on = list(k);
    return (
      <div className="ce-relgroup">
        <span className="small">{c(label)}{on.length === 0 && <span className="muted"> · {c(empty)}</span>}</span>
        <div className="ce-chips">
          {all.length === 0 && <span className="muted small">{c('settings.noneDefined')}</span>}
          {all.map((x) => (
            <label key={x.id} className="check check-inline">
              <input type="checkbox" checked={on.includes(x.id)} disabled={disabled}
                onChange={(e) => onChange({ [k]: e.target.checked ? [...on, x.id] : on.filter((v) => v !== x.id) })} />
              {x.label}
            </label>
          ))}
        </div>
      </div>
    );
  };
  const units = choices?.units ?? [];
  const valid = list('validUnits');
  const defaults = valid.length ? units.filter((u) => valid.includes(u.id)) : units;
  const types = node.fieldtype === 'objectbricks' ? choices?.objectbricks ?? [] : choices?.fieldcollections ?? [];
  return (
    <fieldset className="ce-group">
      <legend>{c('settings.picked')}</legend>
      {has('validUnits') && chips('validUnits', units, 'settings.validUnits', 'settings.anyUnit')}
      {has('defaultUnit') && (
        <label className="field">
          <span>{c('settings.defaultUnit')}</span>
          <select className="input" value={node.defaultUnit == null ? '' : String(node.defaultUnit)} disabled={disabled} onChange={(e) => onChange({ defaultUnit: e.target.value || null })}>
            <option value="">{c('settings.noUnit')}</option>
            {defaults.map((u) => <option key={u.id} value={u.id}>{u.label}</option>)}
          </select>
        </label>
      )}
      {has('allowedTypes') && chips('allowedTypes', types, node.fieldtype === 'objectbricks' ? 'settings.allowedBricks' : 'settings.allowedCollections', 'settings.anyType')}
      {has('allowedClassId') && (
        <label className="field">
          <span>{c('settings.allowedClassId')}</span>
          <select className="input" value={node.allowedClassId == null ? '' : String(node.allowedClassId)} disabled={disabled} onChange={(e) => onChange({ allowedClassId: e.target.value || null })}>
            <option value="">{c('settings.choose')}</option>
            {classes.map((x) => <option key={x.id} value={x.name}>{x.name}</option>)}
          </select>
        </label>
      )}
      {PICKED.map((k) => errors[`${path}.${k}`] && <p key={k} className="form-error">{errors[`${path}.${k}`]}</p>)}
    </fieldset>
  );
}

const ASSET_TYPES = ['image', 'text', 'audio', 'video', 'document', 'archive', 'unknown', 'folder'];
const DOCUMENT_TYPES = ['page', 'snippet', 'link', 'hardlink', 'email', 'folder'];

function RelationEditor({ node, has, classes, disabled, onChange }: { node: EditNode; has: (k: string) => boolean; classes: { id: string; name: string }[]; disabled: boolean; onChange: Props['onChange'] }) {
  const { c } = useClassText();
  const chosen = (key: string, field: string) => (Array.isArray(node[key]) ? (node[key] as Record<string, string>[]).map((x) => x[field]) : []);
  const toggle = (key: string, field: string, value: string, on: boolean) => {
    const list = chosen(key, field);
    onChange({ [key]: (on ? [...list, value] : list.filter((x) => x !== value)).map((v) => ({ [field]: v })) });
  };
  const group = (key: string, field: string, values: string[], label: ClassKey) =>
    has(key) && (
      <div className="ce-relgroup">
        <span className="small">{c(label)}{chosen(key, field).length === 0 && <span className="muted"> · {c('settings.anyClass')}</span>}</span>
        <div className="ce-chips">
          {values.map((v) => (
            <label key={v} className="check check-inline">
              <input type="checkbox" checked={chosen(key, field).includes(v)} disabled={disabled} onChange={(e) => toggle(key, field, v, e.target.checked)} />
              {v}
            </label>
          ))}
        </div>
      </div>
    );
  return (
    <fieldset className="ce-group">
      <legend>{c('settings.allowed')}</legend>
      <div className="ce-flags">
        {(['objectsAllowed', 'assetsAllowed', 'documentsAllowed'] as const).filter(has).map((key) => (
          <label key={key} className="check">
            <input type="checkbox" checked={!!node[key]} disabled={disabled} onChange={(e) => onChange({ [key]: e.target.checked })} />
            {c(`settings.${key}`)}
          </label>
        ))}
      </div>
      {group('classes', 'classes', classes.map((x) => x.name), 'settings.classes')}
      {group('assetTypes', 'assetTypes', ASSET_TYPES, 'settings.assetTypes')}
      {group('documentTypes', 'documentTypes', DOCUMENT_TYPES, 'settings.documentTypes')}
    </fieldset>
  );
}

/** Any other setting, by the shape of its default: checkbox, number, text or JSON. */
function GenericSetting({ id, label, value, sample, error, disabled, onChange }: {
  id: string; label: string; value: unknown; sample: unknown; error?: string; disabled: boolean; onChange: (v: unknown) => void;
}) {
  const { c } = useClassText();
  const kind = typeof (sample ?? value);
  const structured = (sample ?? value) !== null && kind === 'object';
  const [text, setText] = useState(() => (structured ? JSON.stringify(value, null, 2) : ''));
  const [bad, setBad] = useState(false);
  useEffect(() => {
    if (structured) setText(JSON.stringify(value, null, 2));
    // only when the node changes from outside
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id]);

  if (kind === 'boolean') {
    return (
      <label className="check">
        <input id={id} type="checkbox" checked={!!value} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
        {label}
      </label>
    );
  }
  if (structured) {
    return (
      <label className="field" htmlFor={id}>
        <span>{label} <span className="muted small">{c('settings.json')}</span></span>
        <textarea id={id} className="input mono" rows={3} value={text} disabled={disabled} aria-invalid={bad}
          onChange={(e) => {
            setText(e.target.value);
            try {
              onChange(JSON.parse(e.target.value));
              setBad(false);
            } catch {
              setBad(true);
            }
          }} />
        {bad && <span className="form-error">{c('settings.jsonInvalid')}</span>}
        {error && <span className="form-error">{error}</span>}
      </label>
    );
  }
  return (
    <label className="field" htmlFor={id}>
      <span>{label}</span>
      <input id={id} className="input" value={value == null ? '' : String(value)} disabled={disabled} aria-invalid={!!error}
        onChange={(e) => onChange(kind === 'number' ? toNumber(e.target.value) : e.target.value === '' ? null : e.target.value)} />
      {error && <span className="form-error">{error}</span>}
    </label>
  );
}
