import { useEffect, useState } from 'react';
import type { ClassSchema, DetailField } from '../api/types';
import { FieldRow } from '../detail/FieldRow';
import { sanitizeHtml } from '../fields/sanitize';
import { buildSections, type SectionItem } from '../detail/sections';
import { previewClass } from './api';
import { useClassText } from './text';
import type { ClassDocument } from './types';

/** The edit form built from the unsaved draft, with the same field editors as the detail page. */
export function PreviewPane({ classId, doc }: { classId: string; doc: ClassDocument }) {
  const { c } = useClassText();
  const [schema, setSchema] = useState<ClassSchema | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [values, setValues] = useState<Record<string, unknown>>({});
  const [version, setVersion] = useState(0);
  const body = JSON.stringify(doc);

  useEffect(() => {
    let live = true;
    const timer = window.setTimeout(() => {
      previewClass(classId, JSON.parse(body))
        .then((s) => live && (setSchema(s), setError(null)))
        .catch((e: Error) => live && setError(e.message));
    }, 250);
    return () => {
      live = false;
      window.clearTimeout(timer);
    };
  }, [classId, body, version]);

  const locale = schema?.locales[0] ?? 'en';
  const sections = schema ? buildSections(schema.layout) : [];
  const field = (name: string): DetailField | null => {
    const f = schema?.fields[name];
    return f ? { ...f, access: { view: !f.invisible, edit: !f.noteditable, reason: f.noteditable ? 'readonly' : null } } : null;
  };
  const render = (items: SectionItem[]) =>
    items.map((item, i) => {
      if (item.kind === 'text') return <div key={i} className="layout-text is-wide" dangerouslySetInnerHTML={{ __html: sanitizeHtml(item.html) }} />;
      if (item.kind === 'block') return (
        <div key={i} className="layout-block">
          {item.title && <h4 className="inner-title">{item.title}</h4>}
          <div className="field-grid">{render(item.items)}</div>
        </div>
      );
      const f = field(item.name);
      return f && f.access.view ? (
        <FieldRow key={item.name} field={f} value={values[item.name] ?? null} editing dirty={false} className={schema!.class.name} locale={locale} objectId={null}
          onChange={(v) => setValues((x) => ({ ...x, [item.name]: v }))} />
      ) : null;
    });

  return (
    <div className="ce-preview detail-sections">
      <div className="inline">
        <p className="muted grow">{c('preview.hint')}</p>
        <button type="button" className="btn btn-sm" onClick={() => setVersion((v) => v + 1)}>{c('preview.refresh')}</button>
      </div>
      {error && <p className="banner banner-warn">{c('preview.failed', { message: error })}</p>}
      {!schema && !error && <p className="state">{c('common.loading')}</p>}
      {schema && sections.length === 0 && <p className="state">{c('preview.empty')}</p>}
      {sections.map((s) => (
        <section key={s.id} className="detail-section" aria-labelledby={`pv-${s.id}`}>
          <header className="section-head"><h2 id={`pv-${s.id}`}>{s.title ?? schema?.class.title}</h2></header>
          <div className={`field-grid${s.columns === 1 ? ' is-single' : ''}`}>{render(s.items)}</div>
        </section>
      ))}
    </div>
  );
}
