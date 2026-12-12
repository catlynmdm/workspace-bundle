import { useState } from 'react';
import { useI18n } from '../i18n';
import { metaLabel } from './controls';
import { useDamText, type DamKey } from './text';
import type { Facets } from './types';

/** URL parameters the facets set; each also filters the list on the server. */
export const FILTER_KEYS = ['type', 'ext', 'tag', 'usage', 'missing', 'status'] as const;

interface Choice {
  value: string;
  label: string;
  count: number;
  hint?: string;
}

/** Refine the list like a DAM: every choice shows how many files it leaves. One choice per group. */
export function FacetPanel({ facets, params, onSet }: { facets: Facets; params: URLSearchParams; onSet: (patch: Record<string, string | null>) => void }) {
  const d = useDamText();
  const known: Record<string, string> = { title: d('detail.meta.title'), alt: d('detail.meta.alt'), copyright: d('detail.meta.copyright') };

  type Group = { key: (typeof FILTER_KEYS)[number]; title: string; choices: Choice[] };
  const all: (Group | false | null)[] = [
    facets.status && {
      key: 'status' as const,
      title: d('facet.status'),
      choices: [
        { value: 'active', label: d('status.active'), count: facets.status.active },
        { value: 'expired', label: d('status.expired'), count: facets.status.expired },
      ],
    },
    {
      key: 'type' as const,
      title: d('facet.type'),
      choices: Object.entries(facets.type).map(([value, count]) => ({ value, label: d(`type.${value}` as DamKey), count })),
    },
    {
      key: 'ext' as const,
      title: d('facet.format'),
      choices: Object.entries(facets.ext).map(([value, count]) => ({ value, label: value.toUpperCase(), count })),
    },
    {
      key: 'usage' as const,
      title: d('facet.usage'),
      choices: [
        { value: 'used', label: d('usage.used'), count: facets.usage.used },
        { value: 'unused', label: d('usage.unused'), count: facets.usage.unused },
      ],
    },
    {
      key: 'missing' as const,
      title: d('facet.missing'),
      choices: [...facets.missing]
        .filter((m) => m.count > 0)
        .sort((a, b) => Number(!!b.required) - Number(!!a.required) || b.count - a.count)
        .map((m) => ({ value: m.name, label: metaLabel(m.name, known), count: m.count, hint: m.required ? d('required') : undefined })),
    },
    facets.tag.length > 0 && {
      key: 'tag' as const,
      title: d('detail.tags'),
      choices: facets.tag.map((t) => ({ value: String(t.id), label: t.name, count: t.count })),
    },
  ];
  const groups = all.filter((g): g is Group => !!g && g.choices.length > 0);

  return (
    <>
      {groups.map((g, i) => (
        <FacetGroup key={g.key} index={i + 1} title={g.title} choices={g.choices} value={params.get(g.key) ?? ''} onPick={(v) => onSet({ [g.key]: v })} />
      ))}
    </>
  );
}

function FacetGroup({ index, title, choices, value, onPick }: { index: number; title: string; choices: Choice[]; value: string; onPick: (v: string | null) => void }) {
  const d = useDamText();
  const { number } = useI18n();
  const [more, setMore] = useState(false);
  const shown = more ? choices : choices.slice(0, 5);
  return (
    <fieldset className="dam-facet">
      <legend>
        <span className="dam-facet-n">{index}</span>
        {title}
      </legend>
      <ul>
        {shown.map((c) => (
          <li key={c.value}>
            <label className={`dam-facet-row${value === c.value ? ' is-on' : ''}`}>
              <input type="checkbox" checked={value === c.value} disabled={!c.count && value !== c.value} onChange={(e) => onPick(e.target.checked ? c.value : null)} />
              <span className="dam-facet-label">{c.label}</span>
              {c.hint && <span className="dam-req">{c.hint}</span>}
              <span className="dam-facet-count">{number(c.count)}</span>
            </label>
          </li>
        ))}
      </ul>
      {choices.length > 5 && (
        <button type="button" className="link-btn dam-facet-more" onClick={() => setMore((m) => !m)}>
          {more ? d('less') : d('moreChoices', { n: choices.length - 5 })}
        </button>
      )}
    </fieldset>
  );
}
