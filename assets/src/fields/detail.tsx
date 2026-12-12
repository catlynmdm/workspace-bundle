import { Icon } from '../layout/icons';
import { Link } from 'react-router';
import { useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import type { DetailAsset, RelationRef } from '../api/types';
import { useRelationOptions } from '../api/hooks';
import { AssetPickerDialog } from '../dam/AssetPicker';
import { useI18n } from '../i18n';
import { Empty, isEmpty, optionLabel, registerFieldType, type EditorProps, type ViewProps } from './registry';
import { sanitizeHtml } from './sanitize';
import { ImagePreview, formatSize } from '../components/ImagePreview';

/* Read-only views and editors for the detail, edit and create pages. */

const TEXT_TYPES = ['input', 'email', 'firstname', 'lastname'];

function TextView({ value, i18n }: ViewProps) {
  return isEmpty(value) ? <Empty i18n={i18n} /> : <span className="view-text">{String(value)}</span>;
}

registerFieldType(TEXT_TYPES, {
  view: TextView,
  editor: ({ id, value, onChange, field, invalid }: EditorProps) => (
    <input
      id={id}
      className="input"
      type={field.type === 'email' ? 'email' : 'text'}
      maxLength={field.config?.maxLength ?? undefined}
      aria-invalid={invalid}
      value={(value as string) ?? ''}
      onChange={(e) => onChange(e.target.value)}
    />
  ),
});

registerFieldType('textarea', {
  wide: true,
  view: ({ value, i18n }) => (isEmpty(value) ? <Empty i18n={i18n} /> : <span className="view-text view-multiline">{String(value)}</span>),
  editor: ({ id, value, onChange, invalid }) => (
    <textarea id={id} className="input textarea" rows={4} aria-invalid={invalid} value={(value as string) ?? ''} onChange={(e) => onChange(e.target.value)} />
  ),
});

registerFieldType('wysiwyg', {
  wide: true,
  isEmpty: (v) => isEmpty(v) || String(v).replace(/<[^>]*>/g, '').trim() === '',
  view: ({ value, i18n }) =>
    isEmpty(value) ? <Empty i18n={i18n} /> : <div className="view-html" dangerouslySetInnerHTML={{ __html: sanitizeHtml(String(value)) }} />,
  editor: ({ id, value, onChange, invalid, field }) => <RichText id={id} label={field.title} value={(value as string) ?? ''} onChange={onChange} invalid={invalid} />,
});

/** Small contentEditable editor; the HTML is cleaned the same way as for display. */
// a <label for> can't name a contenteditable box, so it gets the field title directly
function RichText({ id, label, value, onChange, invalid }: { id: string; label: string; value: string; onChange: (v: string) => void; invalid?: boolean }) {
  const { t } = useI18n();
  const [source, setSource] = useState(false);
  const cmd = (name: string) => document.execCommand(name);
  return (
    <div className={`richtext${invalid ? ' is-invalid' : ''}`}>
      <div className="richtext-bar" role="toolbar" aria-label={t('editor.formatting')}>
        <button type="button" onMouseDown={(e) => (e.preventDefault(), cmd('bold'))} aria-label={t('editor.bold')}><b>B</b></button>
        <button type="button" onMouseDown={(e) => (e.preventDefault(), cmd('italic'))} aria-label={t('editor.italic')}><i>I</i></button>
        <button type="button" onMouseDown={(e) => (e.preventDefault(), cmd('insertUnorderedList'))} aria-label={t('editor.list')}>•</button>
        <button type="button" className={source ? 'is-on' : undefined} onClick={() => setSource((s) => !s)}>
          {t('editor.html')}
        </button>
      </div>
      {source ? (
        <textarea id={id} aria-label={label} className="input textarea mono" rows={6} value={value} onChange={(e) => onChange(e.target.value)} />
      ) : (
        <div
          id={id}
          className="richtext-area"
          contentEditable
          role="textbox"
          aria-label={label}
          aria-multiline
          suppressContentEditableWarning
          dangerouslySetInnerHTML={{ __html: sanitizeHtml(value) }}
          onBlur={(e) => onChange(sanitizeHtml(e.currentTarget.innerHTML))}
        />
      )}
    </div>
  );
}

registerFieldType(['numeric', 'slider'], {
  view: ({ value, field, i18n }) => {
    if (isEmpty(value)) return <Empty i18n={i18n} />;
    const d = field.config?.decimalPrecision ?? undefined;
    return <span className="view-num">{i18n.number(Number(value), d != null ? { minimumFractionDigits: d, maximumFractionDigits: d } : undefined)}</span>;
  },
  editor: ({ id, value, onChange, field, invalid }) => {
    const d = field.config?.decimalPrecision;
    return (
      <input
        id={id}
        className="input input-numeric"
        type="number"
        inputMode="decimal"
        step={field.config?.integer ? 1 : d ? 1 / 10 ** d : 'any'}
        min={(field.config?.min as number | null) ?? undefined}
        max={(field.config?.max as number | null) ?? undefined}
        aria-invalid={invalid}
        value={value === null || value === undefined ? '' : String(value)}
        onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)}
      />
    );
  },
});

registerFieldType(['select', 'country', 'language', 'gender'], {
  view: ({ value, field, i18n }) => (isEmpty(value) ? <Empty i18n={i18n} /> : <span>{optionLabel(field, String(value))}</span>),
  editor: ({ id, value, onChange, field, invalid }) => (
    <select id={id} className="input" aria-invalid={invalid} value={(value as string) ?? ''} onChange={(e) => onChange(e.target.value || null)}>
      <option value="">—</option>
      {(field.config?.options ?? []).map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  ),
});

registerFieldType(['multiselect', 'countrymultiselect', 'languagemultiselect'], {
  view: ({ value, field, i18n }) => {
    const list = (value as string[]) ?? [];
    return list.length ? (
      <span className="chips chips-wrap">
        {list.map((v) => (
          <span key={v} className="chip">
            {optionLabel(field, v)}
          </span>
        ))}
      </span>
    ) : (
      <Empty i18n={i18n} />
    );
  },
  editor: ({ id, value, onChange, field }) => <MultiSelectEditor id={id} value={(value as string[]) ?? []} onChange={onChange} field={field} />,
});

/** Chosen values as chips, plus a dropdown to search and tick more. */
function MultiSelectEditor({ id, value, onChange, field }: { id: string; value: string[]; onChange: (v: string[]) => void; field: EditorProps['field'] }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const options = field.config?.options ?? [];
  const needle = q.trim().toLowerCase();
  const shown = needle ? options.filter((o) => o.label.toLowerCase().includes(needle) || o.value.toLowerCase().includes(needle)) : options;
  const toggle = (v: string) => onChange(value.includes(v) ? value.filter((x) => x !== v) : [...value, v]);
  return (
    <div className="mselect">
      {value.length > 0 && (
        <span className="chips chips-wrap">
          {value.map((v) => (
            <span key={v} className="chip chip-x">
              {optionLabel(field, v)}
              <button type="button" aria-label={t('settings.remove', { name: optionLabel(field, v) })} onClick={() => toggle(v)}>
                <Icon name="close" size={11} />
              </button>
            </span>
          ))}
        </span>
      )}
      <Popover.Root open={open} onOpenChange={(o) => { setOpen(o); if (!o) setQ(''); }}>
        <Popover.Trigger id={id} className="input mselect-trigger" aria-label={field.title}>
          <span className="muted">{value.length ? t('editor.addRelation') : t('filter.searchOptions')}</span>
          <Icon name="chevronDown" size={14} />
        </Popover.Trigger>
        <Popover.Portal>
          <Popover.Content className="popover mselect-pop" align="start" sideOffset={6} collisionPadding={12}>
            <input className="input" autoFocus placeholder={t('filter.searchOptions')} value={q} onChange={(e) => setQ(e.target.value)} />
            <div className="checklist-items mselect-list" role="group" aria-label={field.title}>
              {shown.map((o) => (
                <label key={o.value} className="check">
                  <input type="checkbox" checked={value.includes(o.value)} onChange={() => toggle(o.value)} />
                  <span>{o.label}</span>
                </label>
              ))}
              {shown.length === 0 && <p className="muted small checklist-empty">{t('filter.noOptions')}</p>}
            </div>
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>
    </div>
  );
}

function boolLabel(v: unknown, labels: { yes?: string | null; no?: string | null } | undefined, i18n: ViewProps['i18n']) {
  return v ? labels?.yes || i18n.t('value.yes') : labels?.no || i18n.t('value.no');
}

registerFieldType('checkbox', {
  isEmpty: (v) => v === null || v === undefined,
  view: ({ value, field, i18n }) =>
    value === null || value === undefined ? <Empty i18n={i18n} /> : <span className={`pill ${value ? 'pill-on' : 'pill-off'}`}>{boolLabel(value, field.config?.labels, i18n)}</span>,
  editor: ({ id, value, onChange, i18n }) => (
    <label className="check check-inline">
      <input id={id} type="checkbox" checked={!!value} onChange={(e) => onChange(e.target.checked)} />
      <span>{value ? i18n.t('value.yes') : i18n.t('value.no')}</span>
    </label>
  ),
});

registerFieldType('booleanSelect', {
  isEmpty: (v) => v === null || v === undefined,
  view: ({ value, field, i18n }) =>
    value === null || value === undefined ? <Empty i18n={i18n} /> : <span className={`pill ${value ? 'pill-on' : 'pill-off'}`}>{boolLabel(value, field.config?.labels, i18n)}</span>,
  editor: ({ id, value, onChange, field, i18n }) => {
    const labels = field.config?.labels;
    const options: [boolean | null, string][] = [
      [null, labels?.empty || i18n.t('filter.notSet')],
      [true, labels?.yes || i18n.t('value.yes')],
      [false, labels?.no || i18n.t('value.no')],
    ];
    return (
      <div id={id} className="segmented segmented-inline" role="radiogroup" aria-label={field.title}>
        {options.map(([v, label]) => (
          <button key={String(v)} type="button" role="radio" aria-checked={value === v || (v === null && value == null)} className={value === v || (v === null && value == null) ? 'is-on' : undefined} onClick={() => onChange(v)}>
            {label}
          </button>
        ))}
      </div>
    );
  },
});

/** ISO string <-> value of <input type="date|datetime-local"> in local time. */
function toInput(iso: unknown, withTime: boolean): string {
  if (!iso) return '';
  const d = new Date(String(iso));
  if (Number.isNaN(d.getTime())) return '';
  const pad = (n: number) => String(n).padStart(2, '0');
  const date = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  return withTime ? `${date}T${pad(d.getHours())}:${pad(d.getMinutes())}` : date;
}

registerFieldType(['date', 'datetime'], {
  view: ({ value, field, i18n }) => (isEmpty(value) ? <Empty i18n={i18n} /> : <span>{i18n.date(String(value), field.type === 'datetime')}</span>),
  editor: ({ id, value, onChange, field, invalid }) => {
    const withTime = field.type === 'datetime';
    return (
      <input
        id={id}
        className="input input-date"
        type={withTime ? 'datetime-local' : 'date'}
        aria-invalid={invalid}
        value={toInput(value, withTime)}
        onChange={(e) => onChange(e.target.value ? (withTime ? new Date(e.target.value).toISOString() : e.target.value) : null)}
      />
    );
  },
});

registerFieldType(['quantityValue', 'inputQuantityValue'], {
  isEmpty: (v) => !v || isEmpty((v as { value: unknown }).value),
  view: ({ value, field, i18n }) => {
    const q = value as { value: number | string | null; unit: string | null } | null;
    if (!q || isEmpty(q.value)) return <Empty i18n={i18n} />;
    const unit = field.config?.units?.find((u) => u.value === q.unit)?.label ?? '';
    const n = typeof q.value === 'number' ? i18n.number(q.value) : q.value;
    return (
      <span className="view-num">
        {n} <span className="unit">{unit}</span>
      </span>
    );
  },
  editor: ({ id, value, onChange, field, invalid, i18n }) => {
    const q = (value as { value: number | string | null; unit: string | null } | null) ?? { value: null, unit: null };
    return (
      <span className="inline">
        <input
          id={id}
          className="input input-numeric"
          type={field.type === 'quantityValue' ? 'number' : 'text'}
          aria-invalid={invalid}
          value={q.value ?? ''}
          onChange={(e) => onChange({ ...q, value: e.target.value === '' ? null : e.target.value })}
        />
        <select className="input" aria-label={i18n.t('editor.unit')} value={q.unit ?? ''} onChange={(e) => onChange({ ...q, unit: e.target.value || null })}>
          <option value="">—</option>
          {(field.config?.units ?? []).map((u) => (
            <option key={u.value} value={u.value}>
              {u.label}
            </option>
          ))}
        </select>
      </span>
    );
  },
});

/* images */

function AssetCard({ asset }: { asset: DetailAsset }) {
  const { t } = useI18n();
  const [preview, setPreview] = useState<number | null>(null);
  return (
    <div className="asset-card">
      {asset.thumbnail ? (
        <button type="button" className="asset-card-thumb" onClick={() => setPreview(0)} aria-label={t('preview.open', { name: asset.filename })} title={t('preview.open', { name: asset.filename })}>
          <img src={asset.thumbnail} alt={asset.filename} />
          <span className="asset-zoom" aria-hidden><Icon name="eye" size={16} /></span>
        </button>
      ) : (
        <span className="thumb thumb-empty" />
      )}
      <div className="asset-meta">
        <strong title={asset.path}>{asset.filename}</strong>
        <span className="muted small">
          {asset.width && asset.height ? `${asset.width} × ${asset.height} · ` : ''}
          {formatSize(asset.size)}
        </span>
        <span className="asset-actions">
          {asset.thumbnail && (
            <button type="button" className="link-btn" onClick={() => setPreview(0)}>
              <Icon name="eye" size={13} /> {t('preview.preview')}
            </button>
          )}
          <Link className="link-btn" to={`/assets/${asset.id}`}>
            <Icon name="external" size={13} /> {t('preview.openAsset')}
          </Link>
        </span>
      </div>
      <ImagePreview items={[asset]} index={preview} onClose={() => setPreview(null)} />
    </div>
  );
}

/** Opens the asset library; picks one file, or several when multiple. */
function AssetPicker({ onPick, types, multiple = false, exclude, label }: { onPick: (a: DetailAsset[]) => void; types?: string[]; multiple?: boolean; exclude?: number[]; label: string }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button type="button" className="btn btn-sm" onClick={() => setOpen(true)}>{label}</button>
      <AssetPickerDialog
        open={open}
        multiple={multiple}
        types={types}
        exclude={exclude}
        onClose={() => setOpen(false)}
        onPick={(picked) => {
          setOpen(false);
          onPick(picked.map((a) => ({ ...a, mimetype: a.mimetype ?? '' })));
        }}
      />
    </>
  );
}

registerFieldType('image', {
  wide: true,
  isEmpty: (v) => !v,
  view: ({ value, i18n }) => (value ? <AssetCard asset={value as DetailAsset} /> : <Empty i18n={i18n} />),
  editor: ({ value, onChange, i18n }) => (
    <div className="stack">
      {value ? <AssetCard asset={value as DetailAsset} /> : null}
      <span className="inline">
        <AssetPicker types={['image']} label={i18n.t('editor.chooseAsset')} onPick={([a]) => onChange(a)} />
        {value ? (
          <button type="button" className="btn btn-sm" onClick={() => onChange(null)}>
            {i18n.t('editor.remove')}
          </button>
        ) : null}
      </span>
    </div>
  ),
});

/* galleries */

function GalleryView({ items, onChange, i18n }: { items: DetailAsset[]; onChange?: (next: DetailAsset[]) => void; i18n: ViewProps['i18n'] }) {
  const move = (i: number, by: number) => {
    const next = [...items];
    [next[i], next[i + by]] = [next[i + by], next[i]];
    onChange?.(next);
  };
  const [preview, setPreview] = useState<number | null>(null);
  return (
    <>
    <ul className="gallery">
      {items.map((a, i) => (
        <li key={a.id} className="gallery-item" title={a.path}>
          {a.thumbnail ? (
            <button type="button" className="gallery-open" onClick={() => setPreview(i)} aria-label={i18n.t('preview.open', { name: a.filename })}>
              <img src={a.thumbnail} alt={a.filename} loading="lazy" />
            </button>
          ) : (
            <span className="thumb thumb-empty" />
          )}
          {!onChange && (
            <span className="gallery-tools">
              <button type="button" className="icon-btn" aria-label={i18n.t('preview.open', { name: a.filename })} title={i18n.t('preview.preview')} onClick={() => setPreview(i)}>
                <Icon name="eye" size={14} />
              </button>
              <Link className="icon-btn" to={`/assets/${a.id}`} aria-label={i18n.t('preview.openAsset')} title={i18n.t('preview.openAsset')}>
                <Icon name="external" size={14} />
              </Link>
            </span>
          )}
          {onChange && (
            <span className="gallery-tools">
              <button type="button" className="icon-btn" disabled={i === 0} aria-label={i18n.t('editor.moveEarlier', { name: a.filename })} onClick={() => move(i, -1)}>‹</button>
              <button type="button" className="icon-btn" disabled={i === items.length - 1} aria-label={i18n.t('editor.moveLater', { name: a.filename })} onClick={() => move(i, 1)}>›</button>
              <button type="button" className="icon-btn icon-danger" aria-label={i18n.t('settings.remove', { name: a.filename })} onClick={() => onChange(items.filter((x) => x !== a))}>×</button>
            </span>
          )}
        </li>
      ))}
    </ul>
    <ImagePreview items={items.filter((a) => a.thumbnail)} index={preview === null ? null : items.filter((a) => a.thumbnail).indexOf(items[preview])} onClose={() => setPreview(null)} />
    </>
  );
}

registerFieldType('imageGallery', {
  wide: true,
  isEmpty: (v) => !Array.isArray(v) || v.length === 0,
  view: ({ value, i18n }) => {
    const items = (value as DetailAsset[]) ?? [];
    return items.length ? <GalleryView items={items} i18n={i18n} /> : <Empty i18n={i18n} />;
  },
  editor: ({ value, onChange, i18n }) => {
    const items = (value as DetailAsset[]) ?? [];
    return (
      <div className="stack">
        {items.length > 0 && <GalleryView items={items} i18n={i18n} onChange={onChange} />}
        <span className="inline">
          <AssetPicker multiple types={['image']} exclude={items.map((a) => a.id)} label={`+ ${i18n.t('editor.addImages')}`} onPick={(picked) => onChange([...items, ...picked])} />
        </span>
      </div>
    );
  },
});

/* relations */

const RELATIONS = ['manyToOneRelation', 'manyToManyObjectRelation', 'manyToManyRelation', 'advancedManyToManyObjectRelation', 'advancedManyToManyRelation'];

function RelationList({ refs, onRemove }: { refs: RelationRef[]; onRemove?: (r: RelationRef) => void }) {
  const { t } = useI18n();
  return (
    <ul className="rel-list">
      {refs.map((r) => (
        <li key={`${r.type}-${r.id}`}>
          {r.type !== 'object' && <span className="rel-type">{r.type}</span>}
          <span className="rel-main">
            {r.className && !onRemove ? (
              <Link className="rel-label rel-link" to={`/classes/${encodeURIComponent(r.className)}/${r.id}`}>
                {r.label}
              </Link>
            ) : (
              <span className="rel-label">{r.label}</span>
            )}
            {r.identifier ? <span className="rel-path mono">{r.identifier}</span> : r.path && <span className="rel-path muted">{r.path}</span>}
          </span>
          {r.published !== undefined && !onRemove && (
            <span className={`pill ${r.published ? 'pill-on' : 'pill-off'}`}>{r.published ? t('value.published') : t('value.draft')}</span>
          )}
          {onRemove && (
            <button type="button" className="icon-btn icon-danger" aria-label={t('settings.remove', { name: r.label })} onClick={() => onRemove(r)}>
              ×
            </button>
          )}
        </li>
      ))}
    </ul>
  );
}

function RelationPicker({ className, field, locale, selected, onAdd }: { className: string; field: EditorProps['field']; locale: string; selected: RelationRef[]; onAdd: (r: RelationRef) => void }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const options = useRelationOptions(className, field.name, locale, { q });
  const taken = new Set(selected.filter((s) => s.type === 'object').map((s) => s.id));
  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger className="btn btn-sm"><Icon name="plus" size={14} /> {t('editor.addRelation')}</Popover.Trigger>
      <Popover.Portal>
        <Popover.Content className="popover popover-wide" align="start" sideOffset={6} collisionPadding={12}>
          <input className="input" autoFocus placeholder={t('filter.searchOptions')} value={q} onChange={(e) => setQ(e.target.value)} />
          <div className="checklist-items">
            {open &&
              options.data?.map((o) => (
                <button
                  key={o.id}
                  type="button"
                  className="pick-row"
                  disabled={taken.has(o.id)}
                  style={{ paddingLeft: 8 + (q ? 0 : Math.max(0, o.depth - 1)) * 14 }}
                  title={o.path}
                  onClick={() => {
                    onAdd({ type: 'object', id: o.id, label: o.label, path: o.path });
                    if (!field.config?.multiple) setOpen(false);
                  }}
                >
                  {o.label}
                </button>
              ))}
          </div>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}

registerFieldType(RELATIONS, {
  wide: true,
  isEmpty: (v) => !Array.isArray(v) || v.length === 0,
  view: ({ value, i18n }) => {
    const refs = (value as RelationRef[]) ?? [];
    return refs.length ? <RelationList refs={refs} /> : <Empty i18n={i18n} />;
  },
  editor: ({ value, onChange, field, className, locale, i18n }) => {
    const refs = (value as RelationRef[]) ?? [];
    const multiple = field.config?.multiple !== false;
    return (
      <div className="stack">
        {refs.length > 0 && <RelationList refs={refs} onRemove={(r) => onChange(refs.filter((x) => x !== r))} />}
        <span className="inline">
          {field.config?.objects !== false && (
            <RelationPicker
              className={className}
              field={field}
              locale={locale}
              selected={refs}
              onAdd={(r) => onChange(multiple ? [...refs, r] : [r])}
            />
          )}
          {field.config?.assets === true && (
            <AssetPicker
              multiple={multiple}
              types={(field.config.assetTypes as string[] | undefined) ?? []}
              exclude={refs.filter((r) => r.type === 'asset').map((r) => r.id)}
              label={`+ ${i18n.t('editor.addAsset')}`}
              onPick={(picked) => {
                const added = picked.map((a) => ({ type: 'asset', id: a.id, label: a.filename, path: a.path }));
                onChange(multiple ? [...refs, ...added] : added.slice(0, 1));
              }}
            />
          )}
        </span>
      </div>
    );
  },
});
