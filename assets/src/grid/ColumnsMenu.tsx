import { useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import type { ClassConfig, ClassSchema } from '../api/types';
import { useI18n } from '../i18n';

interface Props {
  schema: ClassSchema;
  config: ClassConfig;
  columns: string[];
  custom: boolean;
  onChange: (columns: string[] | null) => void;
}

/** Per-view column choice: any grid field, in any order. */
export function ColumnsMenu({ schema, config, columns, custom, onChange }: Props) {
  const { t } = useI18n();
  const [q, setQ] = useState('');
  const all = { ...schema.fields, ...schema.systemFields };
  const label = (name: string) => config.grid.columns.find((c) => c.field === name)?.label || all[name]?.title || name;
  const others = Object.values(all)
    .filter((f) => f.capabilities.grid && !f.invisible && !columns.includes(f.name))
    .filter((f) => !q || f.title.toLowerCase().includes(q.toLowerCase()));

  const move = (i: number, dir: -1 | 1) => {
    const next = [...columns];
    const j = i + dir;
    if (j < 0 || j >= next.length) return;
    [next[i], next[j]] = [next[j], next[i]];
    onChange(next);
  };

  return (
    <Popover.Root>
      <Popover.Trigger className={`btn btn-sm${custom ? ' is-modified' : ''}`}>{t('columns.button')}</Popover.Trigger>
      <Popover.Portal>
        <Popover.Content className="popover popover-wide" align="end" sideOffset={6} collisionPadding={12}>
          <div className="popover-title">{t('columns.shown')}</div>
          <ul className="colist">
            {columns.map((name, i) => (
              <li key={name}>
                <label className="check">
                  <input
                    type="checkbox"
                    checked
                    disabled={columns.length === 1}
                    onChange={() => onChange(columns.filter((c) => c !== name))}
                  />
                  <span>{label(name)}</span>
                </label>
                <span className="colist-move">
                  <button type="button" className="icon-btn" aria-label={t('columns.up', { name: label(name) })} disabled={i === 0} onClick={() => move(i, -1)}>
                    ↑
                  </button>
                  <button
                    type="button"
                    className="icon-btn"
                    aria-label={t('columns.down', { name: label(name) })}
                    disabled={i === columns.length - 1}
                    onClick={() => move(i, 1)}
                  >
                    ↓
                  </button>
                </span>
              </li>
            ))}
          </ul>
          <div className="popover-title">{t('columns.add')}</div>
          <input className="input" placeholder={t('filter.searchOptions')} value={q} onChange={(e) => setQ(e.target.value)} />
          <ul className="colist colist-scroll">
            {others.map((f) => (
              <li key={f.name}>
                <label className="check">
                  <input type="checkbox" checked={false} onChange={() => onChange([...columns, f.name])} />
                  <span>{f.title}</span>
                  {f.localized && <span className="tag tag-xs">{t('columns.localized')}</span>}
                </label>
              </li>
            ))}
          </ul>
          {custom && (
            <div className="popover-actions">
              <button type="button" className="btn btn-sm" onClick={() => onChange(null)}>
                {t('columns.reset')}
              </button>
            </div>
          )}
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}
