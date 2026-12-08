import { useMemo, useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { useQuery } from '@tanstack/react-query';
import { api } from '../api/client';
import { useClassText, type ClassKey } from './text';

type IconSet = { set: string; icons: string[] };

const useIcons = (enabled: boolean) =>
  useQuery({
    queryKey: ['class-editor', 'icons'],
    queryFn: () => api<{ sets: IconSet[] }>('/class-editor/icons').then((r) => r.sets),
    staleTime: Infinity,
    enabled,
  });

const nameOf = (path: string) => path.replace(/^.*\//, '').replace(/\.svg$/, '').replace(/[-_]/g, ' ');

/** An icon from the admin's icon sets, or any image path typed in. */
export function IconPicker({ id, value, disabled, onChange }: { id: string; value: string | null; disabled: boolean; onChange: (v: string | null) => void }) {
  const { c } = useClassText();
  const [open, setOpen] = useState(false);
  const [set, setSet] = useState('color');
  const [q, setQ] = useState('');
  const icons = useIcons(open);
  const list = useMemo(() => {
    const all = icons.data?.find((s) => s.set === set)?.icons ?? [];
    return q ? all.filter((p) => nameOf(p).includes(q.toLowerCase())) : all;
  }, [icons.data, set, q]);

  return (
    <span className="ce-icon-picker">
      <Popover.Root open={open} onOpenChange={setOpen}>
        <Popover.Trigger asChild>
          <button type="button" className="btn btn-sm ce-icon-current" disabled={disabled} aria-label={c('icons.choose')}>
            {value ? <img src={value} alt="" width={20} height={20} /> : <span className="ce-icon-none" aria-hidden />}
            {c('icons.choose')}
          </button>
        </Popover.Trigger>
        <Popover.Portal>
          <Popover.Content className="popover ce-icon-pop" align="start" sideOffset={4}>
            <div className="inline">
              <div className="ce-icon-sets" role="tablist" aria-label={c('icons.sets')}>
                {(icons.data ?? []).map((s) => (
                  <button key={s.set} type="button" role="tab" aria-selected={s.set === set} className={`ce-layout-chip${s.set === set ? ' is-on' : ''}`} onClick={() => setSet(s.set)}>
                    {c(`icons.set.${s.set}` as ClassKey)}
                  </button>
                ))}
              </div>
              <input className="input input-sm grow" type="search" placeholder={c('icons.search')} aria-label={c('icons.search')} value={q} onChange={(e) => setQ(e.target.value)} />
            </div>
            {icons.isLoading && <p className="state">{c('common.loading')}</p>}
            <div className="ce-icon-grid">
              {list.map((p) => (
                <button key={p} type="button" className={`ce-icon-cell${p === value ? ' is-on' : ''}`} title={nameOf(p)} aria-label={nameOf(p)}
                  onClick={() => { onChange(p); setOpen(false); }}>
                  <img src={p} alt="" width={24} height={24} loading="lazy" />
                </button>
              ))}
            </div>
            {icons.isSuccess && list.length === 0 && <p className="state small">{c('icons.none')}</p>}
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>
      <input id={id} className="input mono grow" value={value ?? ''} disabled={disabled} onChange={(e) => onChange(e.target.value || null)} />
      {value && !disabled && (
        <button type="button" className="btn btn-sm" onClick={() => onChange(null)}>{c('icons.clear')}</button>
      )}
    </span>
  );
}
