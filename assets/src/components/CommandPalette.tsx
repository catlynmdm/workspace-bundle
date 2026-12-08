import { useEffect, useMemo, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router';
import { api } from '../api/client';
import { useClasses } from '../api/hooks';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';

interface SearchGroup {
  kind: 'objects' | 'assets' | 'documents';
  class?: string;
  title: string;
  total: number;
  items: { id: number; title: string; sub: string | null; path: string; url?: string }[];
}

interface Entry {
  key: string;
  title: string;
  sub?: string;
  kind: string;
  go: () => void;
}

/** Ctrl/Cmd+K: jump to a class, or find objects, assets and documents by name. */
export function CommandPalette({ locale }: { locale: string }) {
  const { t } = useI18n();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [active, setActive] = useState(0);
  const classes = useClasses();

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setOpen((o) => !o);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  useEffect(() => {
    const id = window.setTimeout(() => setTerm(q.trim()), 250);
    return () => window.clearTimeout(id);
  }, [q]);

  const results = useQuery({
    queryKey: ['search', term, locale],
    queryFn: () => api<{ groups: SearchGroup[] }>(`/search?q=${encodeURIComponent(term)}&locale=${encodeURIComponent(locale)}`),
    enabled: open && term.length > 1,
    staleTime: 30_000,
  });

  const close = () => {
    setOpen(false);
    setQ('');
  };

  // assets and documents open in the classic admin when it is there, else their own URL
  const openElement = (type: 'asset' | 'document', item: SearchGroup['items'][number]) => {
    const url = bootstrap.adminUrl ? `${bootstrap.adminUrl}/login/deeplink?${type}_${item.id}_${type === 'asset' ? 'image' : 'page'}` : item.url;
    if (url) window.open(url, '_blank', 'noopener');
  };

  const entries = useMemo<Entry[]>(() => {
    const out: Entry[] = [];
    const needle = q.trim().toLowerCase();
    (classes.data ?? [])
      .filter((c) => !needle || c.title.toLowerCase().includes(needle))
      .forEach((c) =>
        out.push({ key: `c-${c.id}`, title: c.title, kind: t('palette.class'), go: () => navigate(`/classes/${c.name}`) }),
      );
    if (term.length > 1) {
      for (const g of results.data?.groups ?? []) {
        const kind = g.kind === 'objects' ? g.title : t(`palette.${g.kind}`);
        g.items.forEach((item) =>
          out.push({
            key: `${g.class ?? g.kind}-${item.id}`,
            title: item.title,
            sub: [item.sub, item.path].filter(Boolean).join(' · '),
            kind,
            go: () =>
              g.kind === 'objects' ? navigate(`/classes/${g.class}/${item.id}`) : openElement(g.kind === 'assets' ? 'asset' : 'document', item),
          }),
        );
        if (g.kind === 'objects' && g.total > g.items.length) {
          out.push({
            key: `all-${g.class}`,
            title: t('palette.allIn', { term, cls: g.title, count: g.total }),
            kind,
            go: () => navigate(`/classes/${g.class}?q=${encodeURIComponent(term)}`),
          });
        }
      }
    }
    return out;
  }, [classes.data, q, term, results.data, navigate, t]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => setActive(0), [term, q]);
  const loading = results.isFetching;

  return (
    <Dialog.Root open={open} onOpenChange={(o) => (o ? setOpen(true) : close())}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog palette" aria-describedby={undefined}>
          <Dialog.Title className="sr-only">{t('palette.title')}</Dialog.Title>
          <input
            className="palette-input"
            autoFocus
            placeholder={t('palette.placeholder')}
            value={q}
            role="combobox"
            aria-expanded
            aria-controls="palette-list"
            aria-activedescendant={entries[active] ? `pal-${entries[active].key}` : undefined}
            onChange={(e) => setQ(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive((a) => Math.min(entries.length - 1, a + 1));
              } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive((a) => Math.max(0, a - 1));
              } else if (e.key === 'Enter' && entries[active]) {
                entries[active].go();
                close();
              }
            }}
          />
          <ul className="palette-list" id="palette-list" role="listbox">
            {entries.map((e, i) => (
              <li
                key={e.key}
                id={`pal-${e.key}`}
                role="option"
                aria-selected={i === active}
                className={i === active ? 'is-active' : undefined}
                onMouseEnter={() => setActive(i)}
                onClick={() => {
                  e.go();
                  close();
                }}
              >
                <span className="palette-main">
                  <span className="palette-title">{e.title}</span>
                  {e.sub && <span className="palette-sub">{e.sub}</span>}
                </span>
                <span className="palette-kind">{e.kind}</span>
              </li>
            ))}
            {!entries.length && !loading && <li className="palette-empty">{t('palette.none')}</li>}
            {loading && <li className="palette-empty">{t('list.loading')}</li>}
          </ul>
          <div className="palette-foot muted">{t('palette.hint')}</div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
