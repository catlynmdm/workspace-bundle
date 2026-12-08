import { Fragment, useEffect, useMemo, useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { Icon } from '../layout/icons';
import { useI18n } from '../i18n';
import { searchElements } from './api';
import { MODULES, ACTIONS, availableCells, cellState, rowCount, toggleCell, toggleRow } from './matrix';
import { useAccessText } from './text';
import { Glyph, TriCheck } from './ui';
import type { AccessMeta, AccessState, AuditEntry, Effective, ElementType, WorkspaceRow } from './types';
import { LocaleLabel } from '../components/Flag';

type SetState = (next: AccessState) => void;

const FLAGS: Record<ElementType, (keyof WorkspaceRow)[]> = {
  object: ['list', 'view', 'save', 'publish', 'unpublish', 'delete', 'rename', 'create', 'settings', 'versions', 'properties'],
  document: ['list', 'view', 'save', 'publish', 'unpublish', 'delete', 'rename', 'create', 'settings', 'versions', 'properties'],
  asset: ['list', 'view', 'publish', 'delete', 'rename', 'create', 'settings', 'versions', 'properties'],
};

export function ModuleMatrix({ state, meta, disabled, onChange }: { state: AccessState; meta: AccessMeta; disabled?: boolean; onChange: SetState }) {
  const { a } = useAccessText();
  const known = useMemo(() => new Set(meta.permissions.map((p) => p.key)), [meta]);
  const modules = MODULES.filter((m) => availableCells(m, known).length > 0);
  return (
    <div className="table-scroll">
      <table className="acc-matrix">
        <thead>
          <tr>
            <th scope="col">{a('matrix.module')}</th>
            {ACTIONS.map((action) => <th key={action} scope="col">{a(`matrix.action.${action}`)}</th>)}
            <th scope="col">{a('matrix.all')}</th>
          </tr>
        </thead>
        <tbody>
          {modules.map((m) => {
            const cells = availableCells(m, known);
            const [on, total] = rowCount(state, m, known);
            const label = a(`matrix.module.${m.id}` as never);
            return (
              <tr key={m.id}>
                <th scope="row"><Icon name={m.icon} size={16} /> {label}</th>
                {ACTIONS.map((action) => {
                  if (!cells.includes(action)) return <td key={action}><span className="acc-na" title={a('matrix.na')} /></td>;
                  const cs = cellState(state, m, action);
                  return (
                    <td key={action}>
                      <TriCheck checked={cs === 'on'} partial={cs === 'partial'} disabled={disabled}
                        label={`${label}: ${a(`matrix.action.${action}`)}`}
                        onChange={(v) => onChange(toggleCell(state, m, action, v))} />
                    </td>
                  );
                })}
                <td>
                  <button type="button" className="acc-count" disabled={disabled}
                    aria-label={`${on}/${total} ${label}: ${a('matrix.all')}`}
                    onClick={() => onChange(toggleRow(state, m, on < total, known))}>
                    {on}/{total}
                  </button>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
      <p className="muted small">{a('matrix.note')}</p>
    </div>
  );
}

export function PermissionList({ state, meta, disabled, onChange }: { state: AccessState; meta: AccessMeta; disabled?: boolean; onChange: SetState }) {
  const { a, describe, group } = useAccessText();
  const [q, setQ] = useState('');
  const groups = useMemo(() => {
    const out = new Map<string, AccessMeta['permissions']>();
    const needle = q.trim().toLowerCase();
    for (const p of meta.permissions) {
      if (needle && !`${p.key} ${p.label} ${describe(p.key) ?? ''}`.toLowerCase().includes(needle)) continue;
      out.set(p.group, [...(out.get(p.group) ?? []), p]);
    }
    return [...out.entries()];
  }, [meta, q, describe]);
  const toggle = (key: string, on: boolean) =>
    onChange({ ...state, permissions: on ? [...state.permissions, key].sort() : state.permissions.filter((k) => k !== key) });

  return (
    <div className="stack">
      <input className="input acc-filter" type="search" placeholder={a('perm.filter')} aria-label={a('perm.filter')}
        value={q} onChange={(e) => setQ(e.target.value)} />
      {groups.map(([g, perms]) => (
        <fieldset key={g} className="acc-group">
          <legend>{group(g)}</legend>
          {perms.map((p) => (
            <label key={p.key} className="acc-perm">
              <input type="checkbox" checked={state.permissions.includes(p.key)} disabled={disabled}
                onChange={(e) => toggle(p.key, e.target.checked)} />
              <span>
                <strong>{p.label}</strong> <code className="muted">{p.key}</code>
                {describe(p.key) && <span className="muted small acc-desc">{describe(p.key)}</span>}
              </span>
            </label>
          ))}
        </fieldset>
      ))}
    </div>
  );
}

function PathPicker({ type, taken, onPick }: { type: ElementType; taken: string[]; onPick: (path: string) => void }) {
  const { a } = useAccessText();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [items, setItems] = useState<{ id: number; path: string; type: string }[]>([]);
  useEffect(() => {
    if (!open) return;
    const timer = window.setTimeout(() => searchElements(type, q).then(setItems).catch(() => setItems([])), 200);
    return () => window.clearTimeout(timer);
  }, [open, q, type]);
  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger asChild>
        <button type="button" className="btn btn-sm"><Glyph name="plus" size={14} /> {a('ws.add')}</button>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content className="popover popover-wide" align="start" sideOffset={4}>
          <input className="input" type="search" autoFocus placeholder={a('ws.addPlaceholder')} aria-label={a('ws.addPlaceholder')}
            value={q} onChange={(e) => setQ(e.target.value)} />
          <ul className="acc-picker" role="listbox" aria-label={a('ws.path')}>
            {items.map((item) => (
              <li key={item.id}>
                <button type="button" role="option" aria-selected={false} disabled={taken.includes(item.path)}
                  onClick={() => { onPick(item.path); setOpen(false); setQ(''); }}>
                  <Icon name={item.type === 'folder' ? 'assets' : 'class'} size={14} /> <span className="mono">{item.path}</span>
                </button>
              </li>
            ))}
          </ul>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}

function ListPicker({ label, options, value, empty, onChange, disabled }: {
  label: string;
  options: { id: string; label: string; locale?: string; group?: string; chip?: string }[];
  value: string[];
  empty: string;
  disabled?: boolean;
  onChange: (v: string[]) => void;
}) {
  return (
    <Popover.Root>
      <Popover.Trigger asChild>
        <button type="button" className="btn btn-sm acc-listpick" disabled={disabled} aria-label={label}>
          {value.length ? value.map((v) => { const o = options.find((x) => x.id === v); return o?.chip ?? o?.label ?? v; }).join(', ') : empty}
        </button>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content className="popover" align="start" sideOffset={4}>
          <div className="popover-title">{label}</div>
          <div className="checklist-items">
            {options.map((o, i) => (
              <Fragment key={o.id}>
              {o.group && o.group !== options[i - 1]?.group && <div className="checklist-group">{o.group}</div>}
              <label className="check">
                <input type="checkbox" checked={value.includes(o.id)}
                  onChange={(e) => onChange(e.target.checked ? [...value, o.id] : value.filter((v) => v !== o.id))} />
                {o.locale ? <LocaleLabel locale={o.locale} /> : o.label}
              </label>
              </Fragment>
            ))}
          </div>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}

export function WorkspacesEditor({ state, meta, disabled, errors, onChange }: {
  state: AccessState;
  meta: AccessMeta;
  disabled?: boolean;
  errors?: Record<string, string>;
  onChange: SetState;
}) {
  const { a } = useAccessText();
  const [type, setType] = useState<ElementType>('object');
  const rows = state.workspaces[type];
  const flags = FLAGS[type];
  const languages = meta.languages.map((l) => ({ id: l, label: l.toUpperCase(), locale: l }));
  const layouts = meta.layouts.map((l) => {
    const cls = meta.classes.find((c) => c.id === l.classId)?.title ?? l.classId;
    const name = l.main ? a('ws.mainLayout') : l.name;
    return { id: l.id, group: cls, label: name, chip: `${cls}: ${name}` };
  });

  const setRows = (next: WorkspaceRow[]) => onChange({ ...state, workspaces: { ...state.workspaces, [type]: next } });
  const update = (i: number, patch: Partial<WorkspaceRow>) => setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));
  const add = (path: string) => {
    const row = { path, ...Object.fromEntries(flags.map((f) => [f, f === 'list' || f === 'view'])) } as WorkspaceRow;
    if (type === 'object') Object.assign(row, { lView: [], lEdit: [], layouts: [] });
    setRows([...rows, row].sort((x, y) => x.path.localeCompare(y.path)));
  };
  const flagLabel = (f: keyof WorkspaceRow) => (type === 'asset' && f === 'publish' ? a('ws.assetPublish') : a(`ws.flag.${f}` as never));

  return (
    <div className="stack">
      <div className="inline">
        <div className="segmented" role="group" aria-label={a('ws.path')}>
          {(['object', 'asset', 'document'] as ElementType[]).map((t) => (
            <button key={t} type="button" className={t === type ? 'is-on' : undefined} aria-pressed={t === type} onClick={() => setType(t)}>
              {a(`ws.${t}`)} <span className="acc-tab-count">{state.workspaces[t].length}</span>
            </button>
          ))}
        </div>
        <span className="grow" />
        {!disabled && <PathPicker type={type} taken={rows.map((r) => r.path)} onPick={add} />}
      </div>
      {rows.length === 0 ? (
        <p className="state">{a('ws.empty')}</p>
      ) : (
        <div className="table-scroll">
          <table className="cfg-table acc-ws">
            <thead>
              <tr>
                <th scope="col">{a('ws.path')}</th>
                {flags.map((f) => <th key={f} scope="col">{flagLabel(f)}</th>)}
                {type === 'object' && <th scope="col">{a('ws.languages')}</th>}
                {type === 'object' && meta.layouts.length > 0 && <th scope="col">{a('ws.layouts')}</th>}
                <th />
              </tr>
            </thead>
            <tbody>
              {rows.map((row, i) => (
                <tr key={row.path} className={errors?.[`workspaces.${type}.${i}`] ? 'has-error' : undefined}>
                  <th scope="row" className="mono">
                    {row.path}
                    {errors?.[`workspaces.${type}.${i}`] && <div className="form-error">{errors[`workspaces.${type}.${i}`]}</div>}
                  </th>
                  {flags.map((f) => (
                    <td key={f}>
                      <input type="checkbox" className="acc-check" checked={!!row[f]} disabled={disabled}
                        aria-label={`${row.path}: ${flagLabel(f)}`} onChange={(e) => update(i, { [f]: e.target.checked })} />
                    </td>
                  ))}
                  {type === 'object' && (
                    <td className="acc-langs">
                      <ListPicker label={`${row.path}: ${a('ws.languages')} ${a('ws.lView')}`} options={languages} value={row.lView ?? []}
                        empty={`${a('ws.lView')}: ${a('ws.allLanguages')}`} disabled={disabled} onChange={(v) => update(i, { lView: v })} />
                      <ListPicker label={`${row.path}: ${a('ws.languages')} ${a('ws.lEdit')}`} options={languages} value={row.lEdit ?? []}
                        empty={`${a('ws.lEdit')}: ${a('ws.allLanguages')}`} disabled={disabled} onChange={(v) => update(i, { lEdit: v })} />
                    </td>
                  )}
                  {type === 'object' && meta.layouts.length > 0 && (
                    <td>
                      <ListPicker label={`${row.path}: ${a('ws.layouts')}`} options={layouts} value={row.layouts ?? []}
                        empty={a('ws.defaultLayout')} disabled={disabled} onChange={(v) => update(i, { layouts: v })} />
                    </td>
                  )}
                  <td>
                    {!disabled && (
                      <button type="button" className="icon-btn icon-danger" aria-label={a('ws.remove', { path: row.path })}
                        onClick={() => setRows(rows.filter((_, j) => j !== i))}>
                        <Glyph name="bin" />
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="muted small">{a('ws.hint')}</p>
    </div>
  );
}

function CheckGroup({ title, hint, options, value, disabled, onChange }: {
  title: string;
  hint: string;
  options: { id: string; label: string }[];
  value: string[];
  disabled?: boolean;
  onChange: (v: string[]) => void;
}) {
  return (
    <fieldset className="acc-group">
      <legend>{title}</legend>
      <p className="muted small">{hint}</p>
      <div className="checklist-items columns-2">
        {options.map((o) => (
          <label key={o.id} className="check">
            <input type="checkbox" checked={value.includes(o.id)} disabled={disabled}
              onChange={(e) => onChange(e.target.checked ? [...value, o.id] : value.filter((v) => v !== o.id))} />
            {o.label}
          </label>
        ))}
      </div>
    </fieldset>
  );
}

export function AllowedEditor({ state, meta, disabled, onChange }: { state: AccessState; meta: AccessMeta; disabled?: boolean; onChange: SetState }) {
  const { a } = useAccessText();
  const languages = meta.languages.map((l) => ({ id: l, label: l.toUpperCase(), locale: l }));
  return (
    <div className="acc-allowed">
      <CheckGroup title={a('allowed.classes')} hint={a('allowed.classesHint')} disabled={disabled}
        options={meta.classes.map((c) => ({ id: c.id, label: c.title }))} value={state.classes}
        onChange={(classes) => onChange({ ...state, classes })} />
      <div className="stack">
        {meta.docTypes.length > 0 ? (
          <CheckGroup title={a('allowed.docTypes')} hint={a('allowed.docTypesHint')} disabled={disabled}
            options={meta.docTypes.map((d) => ({ id: d.id, label: d.name }))} value={state.docTypes}
            onChange={(docTypes) => onChange({ ...state, docTypes })} />
        ) : (
          <fieldset className="acc-group"><legend>{a('allowed.docTypes')}</legend><p className="muted small">{a('allowed.noDocTypes')}</p></fieldset>
        )}
        <p className="muted small">{a('allowed.assetTypesNote')}</p>
      </div>
      <CheckGroup title={`${a('allowed.translations')}: ${a('allowed.translationsView')}`} hint={a('allowed.translationsHint')} disabled={disabled}
        options={languages} value={state.translationLanguages.view}
        onChange={(view) => onChange({ ...state, translationLanguages: { ...state.translationLanguages, view } })} />
      <CheckGroup title={`${a('allowed.translations')}: ${a('allowed.translationsEdit')}`} hint={a('allowed.translationsHint')} disabled={disabled}
        options={languages} value={state.translationLanguages.edit}
        onChange={(edit) => onChange({ ...state, translationLanguages: { ...state.translationLanguages, edit } })} />
      {meta.perspectives.length > 0 && (
        <CheckGroup title={a('allowed.perspectives')} hint={a('allowed.perspectivesHint')} disabled={disabled}
          options={meta.perspectives.map((p) => ({ id: p, label: p }))} value={state.perspectives}
          onChange={(perspectives) => onChange({ ...state, perspectives })} />
      )}
    </div>
  );
}

export function EffectiveView({ effective, meta, name }: { effective: Effective; meta: AccessMeta; name: string }) {
  const { a } = useAccessText();
  const label = (key: string) => meta.permissions.find((p) => p.key === key)?.label ?? key;
  const source = (s: string[]) => s.map((x) => (x === 'user' ? a('effective.own') : x)).join(', ');
  if (effective.admin) return <p className="notice">{a('effective.admin')}</p>;
  return (
    <div className="stack">
      <p className="muted">{a('effective.intro', { name })}</p>
      <h3 className="acc-h3">{a('effective.permissions')}</h3>
      {effective.permissions.length === 0 ? (
        <p className="muted">{a('effective.none')}</p>
      ) : (
        <table className="cfg-table">
          <thead><tr><th scope="col">{a('perm.permission')}</th><th scope="col">{a('effective.source')}</th></tr></thead>
          <tbody>
            {effective.permissions.map((p) => (
              <tr key={p.key}><td>{label(p.key)} <code className="muted">{p.key}</code></td><td>{source(p.source)}</td></tr>
            ))}
          </tbody>
        </table>
      )}
      {(['object', 'asset', 'document'] as ElementType[]).map((type) => (
        <div key={type}>
          <h3 className="acc-h3">{a(`ws.${type}`)}</h3>
          {effective.workspaces[type].length === 0 ? (
            <p className="muted">{a('effective.none')}</p>
          ) : (
            <table className="cfg-table">
              <thead><tr><th scope="col">{a('ws.path')}</th><th scope="col">{a('matrix.all')}</th><th scope="col">{a('effective.source')}</th></tr></thead>
              <tbody>
                {effective.workspaces[type].map((row) => (
                  <tr key={row.path}>
                    <td className="mono">{row.path}</td>
                    <td>{FLAGS[type].filter((f) => row[f]).map((f) => a(`ws.flag.${f}` as never)).join(', ') || a('effective.none')}</td>
                    <td>{source(row.source)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      ))}
      <h3 className="acc-h3">{a('effective.classes')}</h3>
      <p>{effective.classes.length ? effective.classes.map((id) => meta.classes.find((c) => c.id === id)?.title ?? id).join(', ') : a('effective.unlimited')}</p>
    </div>
  );
}

export function AuditList({ entries }: { entries: AuditEntry[] | undefined }) {
  const { a } = useAccessText();
  const { relative, date } = useI18n();
  if (!entries) return <p className="muted">{a('common.loading')}</p>;
  if (!entries.length) return <p className="muted">{a('audit.empty')}</p>;
  return (
    <ol className="acc-audit">
      {entries.map((e) => (
        <li key={e.id}>
          <div>
            <strong>{a('audit.by', { user: e.user.name, action: a(`audit.action.${e.action}`) })}</strong>{' '}
            <span className="muted">{e.target.name}</span>
          </div>
          <time className="muted small" dateTime={e.date} title={date(e.date, true)}>{relative(e.date)}</time>
          {Object.keys(e.changes).length > 0 && (
            <ul className="acc-changes">
              {Object.entries(e.changes).map(([key, value]) => (
                <li key={key}><code>{key}</code> <span className="muted small">{summarize(value)}</span></li>
              ))}
            </ul>
          )}
        </li>
      ))}
    </ol>
  );
}

// "[before, after]" pairs from the API, made short enough for one line
function summarize(value: unknown): string {
  const short = (v: unknown) => {
    const s = typeof v === 'string' ? v : JSON.stringify(v);
    return s === undefined ? '–' : s.length > 60 ? `${s.slice(0, 57)}…` : s;
  };
  return Array.isArray(value) && value.length === 2 ? `${short(value[0])} → ${short(value[1])}` : short(value);
}
