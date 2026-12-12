import type { AssetRef, RelationRef } from '../api/types';
import { Empty, isEmpty, optionLabel, registerFieldType, registerRenderer, type CellProps } from './registry';
import { CompletenessRing } from '../components/CompletenessRing';

/** Dot and label on a light tint of the place colour. */
export function StatusBadge({ label, color }: { label: string; color?: string | null }) {
  const style = color ? ({ '--status': color } as React.CSSProperties) : undefined;
  return (
    <span className="status-badge" style={style}>
      <span className="status-dot" aria-hidden />
      {label}
    </span>
  );
}

function Text({ value, i18n }: CellProps) {
  if (isEmpty(value)) return <Empty i18n={i18n} />;
  return (
    <span className="cell-text" title={String(value)}>
      {String(value)}
    </span>
  );
}

registerFieldType(['input', 'textarea', 'email', 'firstname', 'lastname', 'wysiwyg'], { cell: Text });

registerFieldType(['numeric', 'slider'], {
  align: 'right',
  cell: ({ value, field, i18n }) => {
    if (isEmpty(value)) return <Empty i18n={i18n} />;
    const n = Number(value);
    if (Number.isNaN(n)) return <Text value={value} field={field} i18n={i18n} />;
    const digits = field.config?.decimalPrecision ?? undefined;
    return (
      <span className="cell-num">
        {i18n.number(n, digits != null ? { minimumFractionDigits: digits, maximumFractionDigits: digits } : undefined)}
      </span>
    );
  },
});

registerFieldType(['select', 'country', 'language', 'gender'], {
  cell: ({ value, field, i18n }) =>
    isEmpty(value) ? <Empty i18n={i18n} /> : <span className="cell-text">{optionLabel(field, String(value))}</span>,
});

registerFieldType('multiselect', {
  cell: ({ value, field, i18n }) => {
    const list = Array.isArray(value) ? (value as string[]) : [];
    if (!list.length) return <Empty i18n={i18n} />;
    return (
      <span className="chips">
        {list.map((v) => (
          <span key={v} className="chip">
            {optionLabel(field, v)}
          </span>
        ))}
      </span>
    );
  },
});

registerFieldType(['checkbox', 'booleanSelect'], {
  align: 'center',
  cell: ({ value, field, i18n }) => {
    if (value === null || value === undefined) return <Empty i18n={i18n} />;
    const labels = field.config?.labels;
    const label = value ? labels?.yes || i18n.t('value.yes') : labels?.no || i18n.t('value.no');
    return <span className={`pill ${value ? 'pill-on' : 'pill-off'}`}>{label}</span>;
  },
});

registerFieldType(['date', 'datetime'], {
  cell: ({ value, field, i18n }) =>
    isEmpty(value) ? (
      <Empty i18n={i18n} />
    ) : (
      <span className="cell-text">{i18n.date(String(value), field.type === 'datetime')}</span>
    ),
});

function Thumbnail({ value, i18n }: CellProps) {
  const asset = value as AssetRef | null;
  if (!asset) return <span className="thumb thumb-empty" aria-label={i18n.t('value.empty')} />;
  return asset.thumbnail ? (
    <img className="thumb" src={asset.thumbnail} alt={asset.filename} loading="lazy" />
  ) : (
    <span className="thumb thumb-empty" title={asset.filename} />
  );
}

registerFieldType('image', { align: 'center', cell: Thumbnail });

/** A gallery in the grid: its first image and how many more there are. */
registerFieldType('imageGallery', {
  align: 'center',
  cell: ({ value, i18n, field }: CellProps) => {
    const items = Array.isArray(value) ? (value as AssetRef[]) : [];
    if (!items.length) return <span className="thumb thumb-empty" aria-label={i18n.t('value.empty')} />;
    return (
      <span className="thumb-stack" title={items.map((a) => a.filename).join(', ')}>
        <Thumbnail value={items[0]} i18n={i18n} field={field} />
        {items.length > 1 && <span className="thumb-more">+{items.length - 1}</span>}
      </span>
    );
  },
});

registerFieldType('system.published', {
  cell: ({ value, i18n }) => (
    <span className={`status ${value ? 'status-on' : 'status-off'}`}>
      {value ? i18n.t('value.published') : i18n.t('value.draft')}
    </span>
  ),
});

registerFieldType(['system.key', 'system.path'], { cell: Text });
registerFieldType('system.workflow', {
  // no stored place yet means the workflow's initial place
  cell: ({ value, field }) => {
    const initial = (field.config?.initial as string[] | undefined)?.[0];
    const places = isEmpty(value) ? (initial ? [initial] : []) : String(value).split(',');
    return (
      <span className="chips">
        {places.map((p) => (
          <StatusBadge key={p} label={optionLabel(field, p)} color={field.config?.options?.find((o) => o.value === p)?.color} />
        ))}
      </span>
    );
  },
});
registerFieldType('system.completeness', {
  align: 'center',
  cell: ({ value, i18n }) => (value === null || value === undefined ? <Empty i18n={i18n} /> : <CompletenessRing score={value as number} size={28} />),
});
registerFieldType('system.id', { align: 'right', cell: ({ value }) => <span className="mono">{String(value)}</span> });
registerFieldType('system.user', {
  cell: ({ value, i18n }) => {
    const user = value as { name?: string } | null;
    return user?.name ? <span className="cell-text">{user.name}</span> : <Empty i18n={i18n} />;
  },
});

registerFieldType(['system.datetime'], {
  cell: ({ value, i18n }) => (isEmpty(value) ? <Empty i18n={i18n} /> : <span>{i18n.date(String(value), true)}</span>),
});

// variants a column config can ask for
registerRenderer('thumbnail', { align: 'center', cell: Thumbnail });
registerRenderer('mono', {
  cell: ({ value, i18n }) => (isEmpty(value) ? <Empty i18n={i18n} /> : <span className="mono">{String(value)}</span>),
});
registerRenderer('badge', {
  cell: ({ value, field, i18n }) => {
    if (field.type === 'system.published') {
      return (
        <span className={`status ${value ? 'status-on' : 'status-off'}`}>
          {value ? i18n.t('value.published') : i18n.t('value.draft')}
        </span>
      );
    }
    if (isEmpty(value)) return <Empty i18n={i18n} />;
    const option = field.config?.options?.find((o) => o.value === String(value));
    return <StatusBadge label={option?.label ?? String(value)} color={option?.color} />;
  },
});
registerRenderer('chip', {
  cell: ({ value, field, i18n }) =>
    isEmpty(value) ? <Empty i18n={i18n} /> : <span className="chip">{optionLabel(field, String(value))}</span>,
});
registerRenderer('relative', {
  cell: ({ value, i18n }) =>
    isEmpty(value) ? (
      <Empty i18n={i18n} />
    ) : (
      <span title={i18n.date(String(value), true)}>{i18n.relative(String(value))}</span>
    ),
});

registerFieldType(['quantityValue', 'inputQuantityValue'], {
  align: 'right',
  cell: ({ value, field, i18n }) => {
    const q = value as { value: number | string; unit: string | null } | null;
    if (!q) return <Empty i18n={i18n} />;
    const digits = field.config?.decimalPrecision ?? undefined;
    const n =
      typeof q.value === 'number'
        ? i18n.number(q.value, digits != null ? { minimumFractionDigits: digits, maximumFractionDigits: digits } : undefined)
        : q.value;
    return (
      <span className="cell-num">
        {n}
        {q.unit && <span className="unit"> {q.unit}</span>}
      </span>
    );
  },
});

registerFieldType(
  ['manyToOneRelation', 'manyToManyObjectRelation', 'manyToManyRelation', 'advancedManyToManyObjectRelation', 'advancedManyToManyRelation'],
  {
    cell: ({ value, i18n }) => {
      const refs = (value as RelationRef[] | null) ?? [];
      if (!refs.length) return <Empty i18n={i18n} />;
      const shown = refs.slice(0, 2);
      return (
        <span className="chips" title={refs.map((r) => r.path ?? r.label).join('\n')}>
          {shown.map((r) => (
            <span key={`${r.type}-${r.id}`} className="chip chip-rel">
              {r.label}
            </span>
          ))}
          {refs.length > shown.length && <span className="chip chip-more">+{refs.length - shown.length}</span>}
        </span>
      );
    },
  },
);

registerRenderer('two-line', {
  cell: ({ value, row, i18n }) =>
    isEmpty(value) ? (
      <Empty i18n={i18n} />
    ) : (
      <span className="two-line">
        <span className="cell-text">{String(value)}</span>
        {row && <span className="two-line-sub">{row.path + row.key}</span>}
      </span>
    ),
});
