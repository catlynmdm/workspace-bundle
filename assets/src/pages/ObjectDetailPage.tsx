import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import * as Popover from '@radix-ui/react-popover';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { useChannels, useClassSchema, useCreateObject, useFolders, useNewObject, useObject, useObjectCompleteness, useSaveObject, useWorkflow } from '../api/hooks';
import type { ClassConfig, DetailField, DetailPayload, DetailSectionConfig, RelationRef } from '../api/types';
import { ApiError } from '../api/client';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { useChannelParam, useDataLocale } from '../useDataLocale';
import { WorkflowMenu } from '../detail/WorkflowMenu';
import { SendActions } from '../detail/SendActions';
import { CompletenessCard } from '../detail/CompletenessCard';
import { HistoryCard } from '../detail/HistoryCard';
import { ErrorState } from '../components/States';
import { buildSections, type Section, type SectionItem } from '../detail/sections';
import { FieldRow, fieldIsEmpty } from '../detail/FieldRow';
import { Icon } from '../layout/icons';
import { detailExtensions } from '../detail/extensions';
import { sanitizeHtml } from '../fields/sanitize';
import { resolveFieldUi } from '../fields/registry';
import { SectionHead } from '../detail/SectionHead';
import { catlynIcon } from '../components/catlynIcons';
import { Flag } from '../components/Flag';
import { ImagePreview } from '../components/ImagePreview';

export type DetailMode = 'view' | 'edit' | 'create';

type Values = Record<string, unknown>;

function errorsOf(err: unknown): Record<string, string> {
  if (err instanceof ApiError && err.status === 422) {
    const body = err.body as { errors?: Record<string, string> } | undefined;
    return body?.errors ?? { _: err.message };
  }
  return { _: err instanceof Error ? err.message : String(err) };
}

/**
 * Detail, edit and create page for any class. Sections come from the class layout
 * (or the custom layout the user picked), fields render through the field registry.
 */
export function ObjectDetailPage({ mode }: { mode: DetailMode }) {
  const { className = '', id } = useParams();
  const objectId = mode === 'create' ? undefined : Number(id);
  const [params, setParams] = useSearchParams();
  const [locale, setLocale] = useDataLocale();
  const layout = params.get('layout');
  const parentParam = Number(params.get('parentId')) || undefined;

  const schemaQuery = useClassSchema(className);
  const existing = useObject(objectId, { locale, layout });
  const blank = useNewObject(mode === 'create' ? className : undefined, { locale, layout, parentId: parentParam });
  const query = mode === 'create' ? blank : existing;
  const payload = query.data;

  const { t } = useI18n();
  if (query.isError) {
    const err = query.error;
    return (
      <div className="page">
        <ErrorState message={err instanceof ApiError && err.status === 404 ? t('detail.notFound') : err.message} onRetry={() => query.refetch()} />
      </div>
    );
  }
  if (!payload || !schemaQuery.data) {
    return <div className="page detail-page"><div className="skeleton-row" style={{ height: 72 }} /><div className="skeleton-row" style={{ height: 320 }} /></div>;
  }
  return (
    <DetailView
      key={`${mode}-${objectId ?? 'new'}`}
      mode={mode}
      className={className}
      payload={payload}
      sectionConfig={schemaQuery.data.config.detail?.sections ?? []}
      headerConfig={schemaQuery.data.config.detail?.header}
      classTitle={schemaQuery.data.schema.class.title}
      locale={locale}
      setLocale={setLocale}
      setLayout={(l) =>
        setParams((prev) => {
          const p = new URLSearchParams(prev);
          if (l === '0') p.delete('layout');
          else p.set('layout', l);
          return p;
        })
      }
      refresh={() => query.refetch()}
      stale={query.isFetching && query.isPlaceholderData}
    />
  );
}

interface ViewProps {
  mode: DetailMode;
  className: string;
  payload: DetailPayload;
  sectionConfig: DetailSectionConfig[];
  headerConfig?: ClassConfig['detail']['header'];
  classTitle: string;
  locale: string;
  setLocale: (l: string) => void;
  setLayout: (l: string) => void;
  refresh: () => void;
  stale: boolean;
}

function DetailView({ mode, className, payload, sectionConfig, headerConfig, classTitle, locale, setLocale, setLayout, refresh, stale }: ViewProps) {
  const i18n = useI18n();
  const { t } = i18n;
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const obj = payload.object;
  const editAll = mode !== 'view';

  const [drafts, setDrafts] = useState<Values>({});
  const [editing, setEditing] = useState<Set<string>>(new Set());
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [conflict, setConflict] = useState(false);
  const [onlyEmpty, setOnlyEmpty] = useState(false);
  const [needle, setNeedle] = useState('');
  const [key, setKey] = useState('');
  const [parent, setParent] = useState(payload.parent ?? null);
  const [savingSection, setSavingSection] = useState<string | null>(null);
  const [preview, setPreview] = useState<number | null>(null);

  const save = useSaveObject(obj.id ?? 0);
  const channels = useChannels();
  const [channelParam, setChannel] = useChannelParam();
  const channel = channelParam ?? channels.data?.[0]?.code ?? '';
  const found = channels.data?.find((c) => c.code === channel);
  const channelName = found ? (found.label ?? found.name) : channel;
  const completeness = useObjectCompleteness(mode === 'view' ? obj.id : null);
  const workflow = useWorkflow(mode === 'view' ? obj.id : null);
  const workflows = workflow.data ?? [];
  const currentScore = completeness.data?.scores.find((s) => s.channel === channel && s.locale === locale);
  const showCompleteness = mode === 'view' && !!completeness.data?.hasRules;
  const showHistory = mode === 'view' && !!obj.id && (workflows.length > 0 || payload.permissions.versions);
  const create = useCreateObject(className);
  const dirty = Object.keys(drafts).length > 0;

  // don't lose unsaved edits on reload or tab close
  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  const sections = useMemo(() => buildSections(payload.layout, sectionConfig, classTitle), [payload.layout, sectionConfig, classTitle]);
  const attributeCount = useMemo(() => Object.values(payload.fields).filter((f) => f.access.view).length, [payload.fields]);
  const valueOf = (name: string) => (name in drafts ? drafts[name] : payload.values[name]);
  const visible = (name: string) => {
    const f = payload.fields[name];
    if (!f || !f.access.view) return false;
    if (onlyEmpty && !fieldIsEmpty(f, valueOf(name))) return false;
    if (needle && !`${f.title} ${f.name}`.toLowerCase().includes(needle.toLowerCase())) return false;
    return true;
  };
  const stats = (s: Section) => {
    const shown = s.fields.filter((n) => payload.fields[n]?.access.view);
    return { total: shown.length, filled: shown.filter((n) => !fieldIsEmpty(payload.fields[n], valueOf(n))).length };
  };

  const scrollTo = (id: string) => document.getElementById(`section-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  const jump = (name: string) => {
    setOnlyEmpty(false);
    setNeedle('');
    window.setTimeout(() => {
      const el = document.querySelector<HTMLElement>(`[data-field="${CSS.escape(name)}"]`);
      if (!el) return;
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      el.classList.add('is-flash');
      window.setTimeout(() => el.classList.remove('is-flash'), 1600);
    }, 50);
  };

  const setValue = (name: string, value: unknown) => {
    setDrafts((d) => ({ ...d, [name]: value }));
    setErrors(({ [name]: _, ...rest }) => rest);
  };
  const leave = (to: string) => {
    if (!dirty || window.confirm(t('detail.discardConfirm'))) navigate(to);
  };
  const listUrl = `/classes/${className}?locale=${locale}`;
  const viewUrl = (oid: number | null) => `/classes/${className}/${oid}${searchParams.toString() ? `?${searchParams}` : ''}`;

  const pick = (names: string[]) => Object.fromEntries(Object.entries(drafts).filter(([n]) => names.includes(n)));

  const submit = async (values: Values, extra: { published?: boolean } = {}) => {
    setErrors({});
    try {
      const result = await save.mutateAsync({ values, locale, layout: payload.layoutId, modificationDate: obj.modificationDate, ...extra });
      setDrafts((d) => Object.fromEntries(Object.entries(d).filter(([n]) => !(n in values))));
      return result;
    } catch (e) {
      if (e instanceof ApiError && e.status === 409) setConflict(true);
      else setErrors(errorsOf(e));
      return null;
    }
  };

  const saveSection = async (s: Section) => {
    setSavingSection(s.id);
    const ok = await submit(pick(s.fields));
    setSavingSection(null);
    if (ok) setEditing((e) => new Set([...e].filter((x) => x !== s.id)));
  };
  const cancelSection = (s: Section) => {
    setDrafts((d) => Object.fromEntries(Object.entries(d).filter(([n]) => !s.fields.includes(n))));
    setErrors({});
    setEditing((e) => new Set([...e].filter((x) => x !== s.id)));
  };
  const saveAll = async () => {
    if (mode === 'create') {
      setErrors({});
      try {
        const created = await create.mutateAsync({ values: drafts, key, parentId: parent?.id ?? obj.parentId, locale, layout: payload.layoutId });
        setDrafts({});
        navigate(`/classes/${className}/${created.object.id}?locale=${locale}`, { replace: true });
      } catch (e) {
        setErrors(errorsOf(e));
      }
      return;
    }
    if (await submit(drafts)) navigate(viewUrl(obj.id), { replace: true });
  };

  const pending = save.isPending || create.isPending;
  const generalError = errors._ ?? (Object.keys(errors).some((n) => !n.startsWith('_') && !payload.fields[n]) ? Object.entries(errors).filter(([n]) => !n.startsWith('_') && !payload.fields[n]).map(([, m]) => m).join(' ') : null);
  const headerExt = detailExtensions('header', className);
  const panelExt = detailExtensions('panel', className);
  const thumb = payload.header.thumbnail?.thumbnail;
  const at = (ts?: number | null) => (ts ? new Date(ts * 1000) : null);
  const changed = at(obj.modificationDate);
  const created = at(obj.creationDate);
  const published = at(obj.publishedDate);
  const title = mode === 'create' ? t('detail.newTitle', { cls: classTitle }) : payload.header.title || obj.key;
  const canPublish = mode === 'view' && !!obj.id && (obj.published ? payload.permissions.unpublish : payload.permissions.publish);
  const publish = canPublish ? (published: boolean) => void submit({}, { published }) : undefined;
  const shownFields = (names: string[] = []) => names.filter((n) => payload.fields[n]?.access.view && !fieldIsEmpty(payload.fields[n], payload.values[n]));
  const badges = shownFields(headerConfig?.badges);
  const meta = shownFields(headerConfig?.meta);

  return (
    <div className={`page detail-page${stale ? ' is-stale' : ''}`}>
      <div className="detail-top">
        <header className="detail-header">
          <div className="detail-hero">
            <button type="button" className="icon-btn detail-back" onClick={() => leave(mode === 'edit' ? viewUrl(obj.id) : listUrl)} aria-label={t('detail.back')}>
              <Icon name="arrowLeft" size={18} />
            </button>
            {thumb && payload.header.thumbnail ? (
              <button type="button" className="detail-thumb detail-thumb-btn" onClick={() => setPreview(0)} aria-label={t('preview.open', { name: payload.header.thumbnail.filename })} title={t('preview.open', { name: payload.header.thumbnail.filename })}>
                <img src={thumb} alt="" />
                <span className="asset-zoom" aria-hidden><Icon name="eye" size={18} /></span>
              </button>
            ) : (
              <span className="detail-thumb detail-thumb-empty" aria-hidden />
            )}
            {payload.header.thumbnail && <ImagePreview items={[payload.header.thumbnail]} index={preview} onClose={() => setPreview(null)} />}
            <div className="detail-title">
              <div className="detail-eyebrow">
                <span>{classTitle}</span>
                {mode !== 'create' && obj.path && (
                  <span className="detail-path" title={obj.fullPath ?? undefined}>
                    {obj.path.replace(/\/$/, '') || '/'}
                  </span>
                )}
              </div>
              <h1 title={title}>{title}</h1>
              <div className="detail-badges">
                {mode !== 'create' && (
                  <span className={`status-pill ${obj.published ? 'is-on' : 'is-off'}`}>
                    <span className="status-dot" aria-hidden />
                    {obj.published ? t('value.published') : t('detail.unpublished')}
                  </span>
                )}
                {payload.header.identifier && (
                  <span className="detail-chip mono" title={t('detail.identifier')}>
                    {payload.header.identifier}
                  </span>
                )}
                {badges.map((n) => (
                  <span key={n} className="detail-chip" title={payload.fields[n].title}>
                    <MetaValue field={payload.fields[n]} value={payload.values[n]} />
                  </span>
                ))}
                {dirty && <span className="pill pill-warn">{t('detail.unsaved')}</span>}
                {mode !== 'create' && obj.id && (
                  <span className="detail-summary">
                    {changed && (
                      <time dateTime={changed.toISOString()} title={`${t('detail.updatedAt')}: ${i18n.date(changed.toISOString(), true)}`}>
                        {t('detail.updatedAt')} {i18n.relative(changed.toISOString())}
                      </time>
                    )}
                    {showCompleteness && (
                      <button type="button" className="detail-check" onClick={() => scrollTo('_completeness')} title={`${t('completeness.title')} · ${locale.toUpperCase()} · ${channelName}`}>
                        <span className={`check-mark${currentScore?.score === 100 ? ' is-done' : ''}`} aria-hidden>
                          <Icon name="check" size={10} />
                        </span>
                        <strong>{currentScore ? `${currentScore.score}%` : '—'}</strong>
                      </button>
                    )}
                    <Popover.Root>
                      <Popover.Trigger className="detail-info" aria-label={t('detail.info')} title={t('detail.info')}>
                        <Icon name="info" size={15} />
                      </Popover.Trigger>
                      <Popover.Portal>
                        <Popover.Content className="popover detail-info-pop" align="start" sideOffset={6}>
                          <div className="popover-title">{t('detail.info')}</div>
                          <dl className="detail-facts">
                              <Fact label={t('detail.pimId')}>
                                <span className="mono">{obj.id}</span>
                                <CopyButton text={String(obj.id)} label={t('detail.copyId')} />
                              </Fact>
                              <Fact label={t('detail.publishedAt')}>
                                {published ? (
                                  <time dateTime={published.toISOString()}>{i18n.date(published.toISOString(), true)}</time>
                                ) : (
                                  <span className="muted">{obj.published ? '—' : t('detail.notPublished')}</span>
                                )}
                              </Fact>
                              <Fact label={t('detail.updatedAt')}>
                                {changed ? (
                                  <time dateTime={changed.toISOString()} title={i18n.date(changed.toISOString(), true)}>
                                    {i18n.relative(changed.toISOString())}
                                    {obj.modifiedBy && <span className="muted"> · {obj.modifiedBy}</span>}
                                  </time>
                                ) : (
                                  '—'
                                )}
                              </Fact>
                              {created && (
                                <Fact label={t('detail.createdAt')}>
                                  <time dateTime={created.toISOString()} title={i18n.date(created.toISOString(), true)}>
                                    {i18n.date(created.toISOString())}
                                  </time>
                                </Fact>
                              )}
                              {obj.owner && <Fact label={t('history.owner')}>{obj.owner}</Fact>}
                              {meta.map((n) => (
                                <Fact key={n} label={payload.fields[n].title}>
                                  <MetaValue field={payload.fields[n]} value={payload.values[n]} />
                                </Fact>
                              ))}
                              {showCompleteness && (
                                <Fact label={t('completeness.title')}>
                                  <button type="button" className="detail-check" onClick={() => scrollTo('_completeness')} title={`${locale.toUpperCase()} · ${channelName}`}>
                                    <span className={`check-mark${currentScore?.score === 100 ? ' is-done' : ''}`} aria-hidden>
                                      <Icon name="check" size={11} />
                                    </span>
                                    <strong>{currentScore ? `${currentScore.score}%` : '—'}</strong>
                                    <span className="check-bar" aria-hidden>
                                      <span style={{ width: `${currentScore?.score ?? 0}%` }} />
                                    </span>
                                  </button>
                                </Fact>
                              )}
                          </dl>
                        </Popover.Content>
                      </Popover.Portal>
                    </Popover.Root>
                  </span>
                )}
              </div>
            </div>
          <div className="detail-actions">
            {headerExt.map(([name, e]) => (
              <e.component key={name} payload={payload} refresh={refresh} />
            ))}
            {mode === 'view' && obj.id && <SendActions className={className} objectId={obj.id} disabled={dirty} />}
            {mode === 'view' && obj.id && workflows.length > 0 && <WorkflowMenu objectId={obj.id} workflows={workflows} disabled={dirty} onHistory={showHistory ? () => scrollTo('_history') : undefined} />}
            {mode === 'view' && obj.id && payload.permissions.save && (
              <Link className="btn btn-primary" to={`/classes/${className}/${obj.id}/edit?${searchParams}`}>
                <Icon name="edit" size={15} /> {t('detail.editAll')}
              </Link>
            )}
            {editAll && (
              <>
                <button type="button" className="btn" onClick={() => leave(mode === 'edit' ? viewUrl(obj.id) : listUrl)}>
                  {t('common.cancel')}
                </button>
                <button type="button" className="btn btn-primary" disabled={pending || (mode === 'edit' && !dirty)} onClick={saveAll}>
                  {pending ? t('detail.saving') : mode === 'create' ? t('detail.create') : t('detail.save')}
                </button>
              </>
            )}
            {mode === 'view' && (payload.layouts.length > 1 || publish) && (
              <Dropdown.Root>
                <Dropdown.Trigger className="btn btn-icon" aria-label={t('detail.more')}>
                  <Icon name="more" size={18} />
                </Dropdown.Trigger>
                <Dropdown.Portal>
                  <Dropdown.Content className="menu" align="end" sideOffset={6}>
                    {payload.layouts.length > 1 && (
                      <>
                        <div className="menu-head">{t('detail.layout')}</div>
                        <Dropdown.RadioGroup value={payload.layoutId} onValueChange={setLayout}>
                          {payload.layouts.map((l) => (
                            <Dropdown.RadioItem key={l.id} value={l.id} className="menu-item" disabled={dirty}>
                              <Dropdown.ItemIndicator className="menu-check">
                                <Icon name="check" size={14} />
                              </Dropdown.ItemIndicator>
                              {l.name}
                            </Dropdown.RadioItem>
                          ))}
                        </Dropdown.RadioGroup>
                        <Dropdown.Separator className="menu-sep" />
                      </>
                    )}
                    {publish && (
                      <Dropdown.Item className="menu-item" disabled={pending || dirty} onSelect={() => publish(!obj.published)}>
                        <Icon name={obj.published ? 'unpublish' : 'publish'} size={15} /> {obj.published ? t('detail.unpublish') : t('detail.publish')}
                      </Dropdown.Item>
                    )}
                  </Dropdown.Content>
                </Dropdown.Portal>
              </Dropdown.Root>
            )}
          </div>
          </div>
        </header>

        <div className="detail-toolbar">
          <div className="detail-tool" role="group" aria-label={t('detail.language')}>
            <Icon name="language" size={15} className="muted" />
            <span className="muted small">{t('detail.dataLocale')}</span>
            <div className="segmented segmented-sm">
              {bootstrap.locales.map((l) => (
                <button
                  key={l}
                  type="button"
                  className={l === locale ? 'is-on' : undefined}
                  aria-pressed={l === locale}
                  disabled={dirty && l !== locale}
                  title={dirty ? t('detail.saveFirst') : undefined}
                  onClick={() => setLocale(l)}
                >
                  <Flag locale={l} />
                  {l.toUpperCase()}
                </button>
              ))}
            </div>
          </div>
          {(channels.data?.length ?? 0) > 1 && (
            <label className="detail-tool">
              <Icon name="integrations" size={15} className="muted" />
              <span className="muted small">{t('app.channel')}</span>
              <select className="input input-sm fsel is-set" value={channel} onChange={(e) => setChannel(e.target.value)}>
                {channels.data!.map((c) => (
                  <option key={c.code} value={c.code}>
                    {c.label ?? c.name}
                  </option>
                ))}
              </select>
            </label>
          )}
          <span className="grow" />
          <label className="switch">
            <input type="checkbox" role="switch" checked={onlyEmpty} onChange={(e) => setOnlyEmpty(e.target.checked)} />
            <span className="switch-track" aria-hidden />
            <span>{t('detail.onlyEmpty')}</span>
          </label>
          <div className="finput detail-find">
            <Icon name="filter" size={14} />
            <input
              className="input input-sm"
              type="search"
              aria-label={t('detail.findField')}
              placeholder={t('detail.filterCount', { count: attributeCount })}
              value={needle}
              onChange={(e) => setNeedle(e.target.value)}
            />
          </div>
        </div>
      </div>

      {conflict && (
        <div className="banner banner-warn" role="alert">
          <span>{t('detail.conflict')}</span>
          <button
            type="button"
            className="btn btn-sm"
            onClick={() => {
              setConflict(false);
              setDrafts({});
              setEditing(new Set());
              refresh();
            }}
          >
            {t('detail.reload')}
          </button>
        </div>
      )}
      {generalError && (
        <div className="banner banner-error" role="alert">
          {generalError}
        </div>
      )}

      <div className="detail-body">
        <SectionNav
          sections={sections}
          stats={stats}
          icon={(s) => sectionIcon(s, payload)}
          editing={editing}
          extra={[
            ...(showCompleteness ? [{ id: '_completeness', title: t('completeness.title'), icon: catlynIcon('quality'), badge: currentScore ? `${currentScore.score}%` : undefined }] : []),
            ...(showHistory ? [{ id: '_history', title: t(workflows.length ? 'history.title' : 'history.titleNoWorkflow'), icon: catlynIcon('history') }] : []),
          ]}
        />
        <div className="detail-sections">
          {mode === 'create' && (
            <CreateCard
              keyValue={key}
              onKey={setKey}
              parent={parent ?? { id: obj.parentId, path: '/' }}
              onParent={setParent}
              keyError={errors._key}
            />
          )}
          {sections.map((s) => {
            const shown = s.fields.filter(visible);
            if (!shown.length && (onlyEmpty || needle)) return null;
            const st = stats(s);
            const isEditing = editAll || editing.has(s.id);
            const canEditSection = payload.permissions.save && s.fields.some((n) => payload.fields[n]?.access.edit);
            const row = (name: string, bare = false) =>
              visible(name) ? (
                <FieldRow
                  key={name}
                  field={payload.fields[name]}
                  value={valueOf(name)}
                  editing={isEditing}
                  dirty={name in drafts}
                  error={errors[name]}
                  className={className}
                  locale={locale}
                  objectId={obj.id}
                  bare={bare}
                  onChange={(v) => setValue(name, v)}
                />
              ) : null;
            const sectionEditing = mode === 'view' && isEditing;
            return (
              <section key={s.id} id={`section-${s.id}`} className={`detail-section${sectionEditing ? ' is-editing' : ''}`} aria-labelledby={`h-${s.id}`}>
                <SectionHead
                  id={s.id}
                  icon={sectionIcon(s, payload)}
                  title={s.title ?? classTitle}
                  count={t(st.total === 1 ? 'detail.property' : 'detail.properties', { count: st.total })}
                  sub={t('detail.filled', { filled: st.filled, total: st.total })}
                >
                  {mode === 'view' &&
                    canEditSection &&
                    (isEditing ? (
                      <>
                        <button type="button" className="btn btn-sm" onClick={() => cancelSection(s)}>
                          {t('common.cancel')}
                        </button>
                        <button type="button" className="btn btn-sm btn-primary" disabled={savingSection === s.id} onClick={() => saveSection(s)}>
                          <Icon name="check" size={14} /> {savingSection === s.id ? t('detail.saving') : t('detail.save')}
                        </button>
                      </>
                    ) : (
                      <button type="button" className="btn btn-sm" onClick={() => setEditing((e) => new Set(e).add(s.id))}>
                        <Icon name="edit" size={14} /> {t('detail.edit')}
                      </button>
                    ))}
                </SectionHead>
                <div className="section-body">
                  {s.display === 'tabs' ? (
                    <FieldTabs names={shown} payload={payload} valueOf={valueOf} render={(n) => row(n, true)} />
                  ) : (
                    <Items items={s.items} columns={s.columns} render={(n) => row(n)} />
                  )}
                </div>
                {sectionEditing && (
                  <footer className="section-foot">
                    <span className="muted small">
                      <Icon name="info" size={13} /> {t('detail.editHint')}
                    </span>
                  </footer>
                )}
              </section>
            );
          })}
          {showHistory && <HistoryCard payload={payload} workflows={workflows} locale={locale} onPublish={publish} busy={pending || dirty} />}
          {showCompleteness && completeness.data && (
            <CompletenessCard
              data={completeness.data}
              payload={payload}
              channel={channel}
              locale={locale}
              onPick={(c, l) => {
                setChannel(c);
                if (!dirty) setLocale(l);
              }}
              onJump={jump}
            />
          )}
          {panelExt.map(([name, e]) => (
            <e.component key={name} payload={payload} refresh={refresh} />
          ))}
        </div>
      </div>
    </div>
  );
}

/** A header badge or meta item: relations by their labels, everything else through the cell renderer. */
function Fact({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="fact">
      <dt>{label}</dt>
      <dd>{children}</dd>
    </div>
  );
}

function CopyButton({ text, label }: { text: string; label: string }) {
  const [done, setDone] = useState(false);
  return (
    <button
      type="button"
      className="fact-copy"
      aria-label={label}
      title={label}
      onClick={() =>
        void navigator.clipboard?.writeText(text).then(() => {
          setDone(true);
          setTimeout(() => setDone(false), 1500);
        })
      }
    >
      <Icon name={done ? 'check' : 'copy'} size={13} />
    </button>
  );
}

function MetaValue({ field, value }: { field: DetailField; value: unknown }) {
  const i18n = useI18n();
  if (Array.isArray(value) && value.every((v) => v && typeof v === 'object' && 'label' in v)) {
    return <>{(value as RelationRef[]).map((r) => r.label).join(', ')}</>;
  }
  return <>{resolveFieldUi(field).cell({ value, field, i18n })}</>;
}

const ICON_BY_TYPE: [string[], string][] = [
  [['manyToOneRelation', 'manyToManyObjectRelation', 'manyToManyRelation', 'advancedManyToManyObjectRelation', 'advancedManyToManyRelation'], 'link'],
  [['image', 'imageGallery', 'video'], 'assets'],
  [['objectbricks', 'fieldcollections', 'classificationstore', 'block'], 'layers'],
  [['wysiwyg', 'textarea'], 'text'],
  [['numeric', 'quantityValue', 'slider'], 'tag'],
];

/** The layout panel's own icon if set, else one that fits most of its fields. */
function sectionIcon(s: Section, payload: DetailPayload): string {
  if (s.icon) return s.icon;
  const types = s.fields.map((n) => payload.fields[n]?.type);
  let best = 'info';
  let most = 0;
  for (const [list, icon] of ICON_BY_TYPE) {
    const n = types.filter((x) => x && list.includes(x)).length;
    if (n > most && n * 2 >= types.length) {
      best = icon;
      most = n;
    }
  }
  return best;
}

/** One tab per field, e.g. related products, up-sell and accessories. */
function FieldTabs({ names, payload, valueOf, render }: { names: string[]; payload: DetailPayload; valueOf: (n: string) => unknown; render: (n: string) => ReactNode }) {
  const [active, setActive] = useState(names[0]);
  const id = useId();
  const current = names.includes(active) ? active : names[0];
  if (!current) return null;
  const count = (n: string) => {
    const v = valueOf(n);
    return Array.isArray(v) ? v.length : fieldIsEmpty(payload.fields[n], v) ? 0 : 1;
  };
  const move = (e: React.KeyboardEvent, i: number) => {
    const next = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : null;
    if (next === null) return;
    const n = names[(next + names.length) % names.length];
    setActive(n);
    document.getElementById(`${id}-tab-${n}`)?.focus();
  };
  return (
    <div className="field-tabs">
      <div className="segmented segmented-sm" role="tablist">
        {names.map((n, i) => (
          <button
            key={n}
            id={`${id}-tab-${n}`}
            type="button"
            role="tab"
            aria-selected={n === current}
            aria-controls={`${id}-panel`}
            tabIndex={n === current ? 0 : -1}
            className={n === current ? 'is-on' : undefined}
            onClick={() => setActive(n)}
            onKeyDown={(e) => move(e, i)}
          >
            {payload.fields[n].title} <span className="tab-count">({count(n)})</span>
          </button>
        ))}
      </div>
      <div id={`${id}-panel`} role="tabpanel" aria-labelledby={`${id}-tab-${current}`} className="field-tabs-panel">
        {render(current)}
      </div>
    </div>
  );
}

function Items({ items, columns, render }: { items: SectionItem[]; columns: 1 | 2; render: (name: string) => ReactNode }): ReactNode {
  const rows: ReactNode[] = [];
  items.forEach((item, i) => {
    if (item.kind === 'field') rows.push(render(item.name));
    else if (item.kind === 'text') rows.push(<div key={`t${i}`} className="layout-text is-wide" dangerouslySetInnerHTML={{ __html: sanitizeHtml(item.html) }} />);
    else {
      const inner = <Items items={item.items} columns={columns} render={render} />;
      rows.push(
        <div key={`b${i}`} className="layout-block is-wide">
          {item.title && <h3><LayoutIcon src={item.icon} />{item.title}</h3>}
          {inner}
        </div>,
      );
    }
  });
  return <div className={`field-grid cols-${columns}`}>{rows}</div>;
}

/** The icon a panel or tab has in the class layout, if any. */
function LayoutIcon({ src }: { src?: string | null }) {
  return src ? <img className="layout-icon" src={src} alt="" width={16} height={16} /> : null;
}

interface ExtraNav {
  id: string;
  title: string;
  icon: string;
  badge?: string;
}

function SectionNav({
  sections,
  stats,
  icon,
  editing,
  extra,
}: {
  sections: Section[];
  stats: (s: Section) => { total: number; filled: number };
  icon: (s: Section) => string;
  editing: Set<string>;
  extra: ExtraNav[];
}) {
  const { t } = useI18n();
  const [active, setActive] = useState<string | null>(sections[0]?.id ?? null);
  const ref = useRef<IntersectionObserver | null>(null);

  // highlight the section closest to the top of the viewport
  useEffect(() => {
    ref.current?.disconnect();
    const io = new IntersectionObserver(
      (entries) => {
        const top = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
        if (top) setActive(top.target.id.replace(/^section-/, ''));
      },
      { rootMargin: '-200px 0px -55% 0px' },
    );
    [...sections, ...extra].forEach((s) => {
      const el = document.getElementById(`section-${s.id}`);
      if (el) io.observe(el);
    });
    ref.current = io;
    return () => io.disconnect();
  }, [sections, extra.length]); // eslint-disable-line react-hooks/exhaustive-deps

  if (sections.length + extra.length < 2) return null;
  const go = (id: string) => {
    document.getElementById(`section-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    setActive(id);
  };
  const link = (id: string, title: string, iconName: string, right: ReactNode, cls = '') => (
    <a
      key={id}
      href={`#section-${id}`}
      className={`${cls}${active === id ? ' is-active' : ''}`.trim() || undefined}
      aria-current={active === id ? 'true' : undefined}
      onClick={(e) => {
        e.preventDefault();
        go(id);
      }}
    >
      <SectionIcon icon={iconName} />
      <span className="nav-title">{title}</span>
      {editing.has(id) && <Icon name="edit" size={13} className="nav-editing" aria-label={t('detail.editing')} />}
      {right}
    </a>
  );
  return (
    <nav className="section-nav" aria-label={t('detail.sectionsNav')}>
      <div className="section-nav-head">
        <Icon name="views" size={15} /> {t('detail.properties.title')}
      </div>
      {sections.map((s) => {
        const st = stats(s);
        return link(
          s.id,
          s.title ?? '',
          icon(s),
          <span className={`count${st.filled < st.total ? ' is-partial' : ''}`} title={t('detail.filled', st)}>
            {st.filled}/{st.total}
          </span>,
        );
      })}
      {extra.map((x) => link(x.id, x.title, x.icon, x.badge ? <span className="count">{x.badge}</span> : null, 'nav-extra'))}
    </nav>
  );
}

/** A layout panel icon (an image URL from the class) or one of ours. */
function SectionIcon({ icon }: { icon: string }) {
  if (icon.startsWith('/') || icon.startsWith('http')) return <img className="nav-icon" src={icon} alt="" />;
  return <Icon name={icon} size={15} className="nav-icon" />;
}

function CreateCard({
  keyValue,
  onKey,
  parent,
  onParent,
  keyError,
}: {
  keyValue: string;
  onKey: (k: string) => void;
  parent: { id: number; path: string };
  onParent: (p: { id: number; path: string }) => void;
  keyError?: string;
}) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const folders = useFolders(q, open);
  return (
    <section className="detail-section">
      <header className="section-head">
        <h2>{t('detail.placement')}</h2>
      </header>
      <div className="field-grid cols-2">
        <div className={`field-row${keyError ? ' has-error' : ''}`}>
          <div className="field-label">
            <label htmlFor="f-_key">{t('detail.key')}</label>
            <span className="badge badge-req">{t('detail.req')}</span>
          </div>
          <div className="field-value">
            <input id="f-_key" className="input mono" autoFocus value={keyValue} aria-invalid={!!keyError} onChange={(e) => onKey(e.target.value)} />
          </div>
          {keyError && <div className="field-error">{keyError}</div>}
        </div>
        <div className="field-row">
          <div className="field-label">
            <label>{t('detail.folder')}</label>
          </div>
          <div className="field-value">
            <Popover.Root open={open} onOpenChange={setOpen}>
              <Popover.Trigger className="btn mono">{parent.path} ▾</Popover.Trigger>
              <Popover.Portal>
                <Popover.Content className="popover popover-wide" align="start" sideOffset={6} collisionPadding={12}>
                  <input className="input" autoFocus placeholder={t('filter.searchOptions')} value={q} onChange={(e) => setQ(e.target.value)} />
                  <div className="checklist-items">
                    {folders.data?.map((f) => (
                      <button
                        key={f.id}
                        type="button"
                        className="pick-row mono"
                        onClick={() => {
                          onParent(f);
                          setOpen(false);
                        }}
                      >
                        {f.path}
                      </button>
                    ))}
                  </div>
                </Popover.Content>
              </Popover.Portal>
            </Popover.Root>
          </div>
        </div>
      </div>
    </section>
  );
}
