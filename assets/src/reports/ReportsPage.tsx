import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { bootstrap } from '../bootstrap';
import { ErrorState } from '../components/States';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { Confirm } from '../access/ui';
import { BarChart, LineChart } from './ReportChart';
import { ReportEditor, blankReport } from './ReportEditor';
import { useDeleteReport, useReportData, useReports, type GroupedResult, type GroupedRow, type ListResult, type Report, type ReportSummary } from './api';
import './reports.css';
import { LocaleSelect } from '../components/Flag';

export function ReportsPage() {
  const { t } = useI18n();
  const { id } = useParams();
  const navigate = useNavigate();
  const reports = useReports();
  const [search, setSearch] = useState('');
  const [editing, setEditing] = useState<Report | null>(null);
  const [locale, setLocale] = useState(bootstrap.locales?.includes(bootstrap.user.language) ? bootstrap.user.language : (bootstrap.locales?.[0] ?? 'en'));

  const list = useMemo(() => reports.data?.reports ?? [], [reports.data]);
  useEffect(() => {
    if (!id && list.length) navigate(`/reports/${list[0].id}`, { replace: true });
  }, [id, list, navigate]);

  const groups = useMemo(() => {
    const q = search.trim().toLowerCase();
    const out = new Map<string, ReportSummary[]>();
    for (const r of list) {
      if (q && !`${r.name} ${r.description} ${r.group}`.toLowerCase().includes(q)) continue;
      const g = r.group || t('report.general');
      out.set(g, [...(out.get(g) ?? []), r]);
    }
    return [...out.entries()];
  }, [list, search, t]);

  const canManage = reports.data?.canManage ?? false;

  return (
    <div className="page rep-page">
      <div className="page-head">
        <div>
          <h1>{t('reports.title')}</h1>
          <p className="muted">
            {t('reports.subtitle')}
            {list.length > 0 && <span className="rep-count">{t('reports.count', { count: list.length })}</span>}
          </p>
        </div>
        {canManage && (
          <button type="button" className="btn btn-primary" onClick={() => setEditing(blankReport(list.find((r) => r.id === id)?.class ?? ''))}>
            <Icon name="plus" size={16} /> {t('report.new')}
          </button>
        )}
      </div>
      {reports.isError && <ErrorState message={reports.error.message} onRetry={() => reports.refetch()} />}
      {reports.data && (
        <div className="rep-split">
          <nav className="rep-nav panel" aria-label={t('reports.title')}>
            <div className="rep-search">
              <Icon name="search" size={16} />
              <input className="input" type="search" placeholder={t('reports.search')} aria-label={t('reports.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
            </div>
            {groups.length === 0 && <p className="muted small rep-pad">{list.length ? t('reports.noMatch') : t('reports.empty')}</p>}
            {groups.map(([group, items]) => (
              <section key={group} className="rep-group">
                <h2>
                  {group} <span>{items.length}</span>
                </h2>
                <ul>
                  {items.map((r) => (
                    <li key={r.id}>
                      <Link to={`/reports/${r.id}`} className={r.id === id ? 'is-on' : undefined} aria-current={r.id === id ? 'page' : undefined}>
                        <span className={`rep-kind rep-kind-${r.type === 'list' ? 'list' : r.chart === 'line' ? 'line' : 'bar'}`} aria-hidden>
                          <Icon name={r.type === 'list' ? 'menu' : r.chart === 'line' ? 'gauge' : 'report'} size={15} />
                        </span>
                        <span className="rep-nav-text">
                          <span className="rep-nav-name">{r.name}</span>
                          {r.description && <span className="rep-nav-desc">{r.description}</span>}
                        </span>
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
            ))}
          </nav>
          <div className="rep-main">
            {id ? (
              <ReportView key={id} id={id} locale={locale} onLocale={setLocale} canManage={canManage} onEdit={setEditing}
                onDeleted={() => navigate('/reports', { replace: true })} />
            ) : (
              !reports.isLoading && <div className="panel rep-empty">{t('reports.empty')}</div>
            )}
          </div>
        </div>
      )}
      {reports.isLoading && <div className="skeleton-row" style={{ height: 320 }} />}
      {editing && (
        <ReportEditor initial={editing} locale={locale} onClose={() => setEditing(null)}
          onSaved={(saved) => {
            setEditing(null);
            navigate(`/reports/${saved}`);
          }} />
      )}
    </div>
  );
}

function ReportView({ id, locale, onLocale, canManage, onEdit, onDeleted }: {
  id: string;
  locale: string;
  onLocale: (l: string) => void;
  canManage: boolean;
  onEdit: (r: Report) => void;
  onDeleted: () => void;
}) {
  const { t, number, date } = useI18n();
  const data = useReportData(id, locale);
  const remove = useDeleteReport();
  const [confirm, setConfirm] = useState(false);
  const [view, setView] = useState<'chart' | 'table'>('chart');

  if (data.isError) return <ErrorState message={data.error.message} onRetry={() => data.refetch()} />;
  if (!data.data) return <div className="panel"><div className="skeleton-row" style={{ height: 280 }} /></div>;

  const { report, result } = data.data;
  const exportUrl = `${bootstrap.apiBase}/reports/${encodeURIComponent(id)}/export.csv?locale=${encodeURIComponent(locale)}`;
  const hasChart = result.type === 'grouped' && report.chart !== 'table';

  return (
    <article className="panel rep-view">
      <header className="rep-head">
        <span className={`rep-head-icon rep-kind-${result.type === 'list' ? 'list' : report.chart === 'line' ? 'line' : 'bar'}`} aria-hidden>
          <Icon name={result.type === 'list' ? 'menu' : report.chart === 'line' ? 'gauge' : 'report'} size={22} />
        </span>
        <div className="rep-head-text">
          <div className="rep-crumbs muted small">
            {report.group || t('report.general')} · {result.type === 'grouped' ? t('report.type.grouped') : t('report.type.list')}
          </div>
          <h2>{report.name}</h2>
          {report.description && <p className="muted">{report.description}</p>}
        </div>
        <div className="rep-actions">
          {(bootstrap.locales?.length ?? 0) > 1 && (
            <LocaleSelect small label={t('report.language')} value={locale} onChange={onLocale} />
          )}
          {canManage && (
            <button type="button" className="btn btn-sm" onClick={() => onEdit(report)}>
              <Icon name="edit" size={15} /> {t('report.editShort')}
            </button>
          )}
          <a className="btn btn-sm btn-primary" href={exportUrl} download>
            <Icon name="download" size={15} /> {t('report.export')}
          </a>
          {canManage && (
            <button type="button" className="icon-btn rep-danger-icon" title={t('report.delete')} aria-label={t('report.delete')} onClick={() => setConfirm(true)}>
              <Icon name="trash" size={16} />
            </button>
          )}
        </div>
      </header>

      <div className="rep-toolbar">
        <div className="rep-cards">
          <StatCard icon="class" label={t('report.objects')} value={number(result.total)} />
          {result.type === 'grouped' && <GroupedCards result={result} />}
          {result.type === 'list' && <StatCard icon="columns" label={t('report.shown')} value={number(result.rows.length)} />}
          {report.conditions.length > 0 && <StatCard icon="filter" label={t('report.conditions')} value={number(report.conditions.length)} />}
        </div>
        <div className="rep-meta">
          {report.modifiedAt && (
            <span className="muted small">
              {t('report.updated')} {date(new Date(report.modifiedAt * 1000).toISOString())}
            </span>
          )}
          {hasChart && (
            <div className="segmented rep-viewswitch" role="radiogroup" aria-label={t('report.view')}>
              {(['chart', 'table'] as const).map((v) => (
                <button key={v} type="button" role="radio" aria-checked={view === v} className={view === v ? 'is-on' : undefined} onClick={() => setView(v)}>
                  {t(v === 'chart' ? 'report.view.chart' : 'report.view.table')}
                </button>
              ))}
            </div>
          )}
        </div>
      </div>

      {result.type === 'grouped' ? <GroupedView result={result} chart={hasChart && view === 'chart' ? report.chart : 'table'} /> : <ListView result={result} className={report.class} />}

      <Confirm open={confirm} danger title={t('report.delete')} body={t('report.deleteBody', { name: report.name })} action={t('report.delete')} busy={remove.isPending}
        onClose={() => setConfirm(false)}
        onConfirm={() => remove.mutate(id, { onSuccess: () => { setConfirm(false); onDeleted(); } })} />
    </article>
  );
}

function StatCard({ icon, label, value, sub, tone }: { icon: string; label: string; value: string; sub?: string; tone?: string }) {
  return (
    <div className={`rep-card${tone ? ` rep-card-${tone}` : ''}`}>
      <span className="rep-card-icon" aria-hidden>
        <Icon name={icon} size={16} />
      </span>
      <span className="rep-card-label">{label}</span>
      <strong className="rep-card-value" title={value}>{value}</strong>
      {sub && <span className="rep-card-sub">{sub}</span>}
    </div>
  );
}

/** Groups, the leading group and the sum or spread of the values, all from the result itself. */
function GroupedCards({ result }: { result: GroupedResult }) {
  const { t, number } = useI18n();
  const label = useLabels(result);
  const isCount = result.metric.fn === 'count';
  const valued = result.rows.filter((r) => r.value !== null && r.key !== null);
  const top = [...valued].sort((a, b) => (b.value ?? 0) - (a.value ?? 0))[0];
  const low = [...valued].sort((a, b) => (a.value ?? 0) - (b.value ?? 0))[0];
  const format = (v: number) => number(v, isCount ? undefined : { maximumFractionDigits: 2 });
  return (
    <>
      <StatCard icon="layers" label={t('report.groups')} value={number(result.groups)} />
      {top && (
        <StatCard
          icon="arrowRight"
          tone="top"
          label={t('report.top')}
          value={label(top)}
          sub={isCount && result.total ? t('report.topShare', { value: format(top.value!), share: number(top.value! / result.total, { style: 'percent', maximumFractionDigits: 1 }) }) : format(top.value!)}
        />
      )}
      {!isCount && low && low !== top && <StatCard icon="arrowRight" tone="low" label={t('report.lowest')} value={label(low)} sub={format(low.value!)} />}
    </>
  );
}

function useLabels(result: GroupedResult) {
  const { t, i18n } = useLabelsI18n();
  const monthFmt = new Intl.DateTimeFormat(i18n, { month: 'short', year: 'numeric' });
  return (row: GroupedRow): string => {
    if (row.key === null) return t('report.notSet');
    if (result.field.kind === 'bool') return row.key === '1' || row.key === 'true' ? t('value.yes') : t('value.no');
    if (result.field.kind === 'date' && /^\d{4}-\d{2}$/.test(row.key)) return monthFmt.format(new Date(`${row.key}-01T00:00:00`));
    return row.label ?? row.key;
  };
}

function useLabelsI18n() {
  const { t } = useI18n();
  return { t, i18n: document.documentElement.lang || navigator.language };
}

function GroupedView({ result, chart }: { result: GroupedResult; chart: 'bar' | 'line' | 'table' }) {
  const { t, number } = useI18n();
  const label = useLabels(result);
  const isCount = result.metric.fn === 'count';
  const format = (v: number) => number(v, isCount ? undefined : { maximumFractionDigits: 2 });
  const metricTitle = isCount ? t('report.metric.count') : `${t(`report.metric.${result.metric.fn}`)} · ${result.metric.field?.title ?? ''}`;

  if (result.rows.length === 0) return <p className="muted rep-pad">{t('report.noData')}</p>;
  return (
    <div className="rep-body">
      <div className="rep-chart-title">
        <strong>{metricTitle}</strong> <span className="muted">{t('report.by', { field: result.field.title })}</span>
      </div>
      {chart === 'bar' && <BarChart rows={result.rows} label={label} format={format} total={isCount ? result.total : undefined} />}
      {chart === 'line' && <LineChart rows={result.rows} label={label} format={format} />}
      {chart === 'table' && (
        <div className="rep-table-wrap">
          <table className="rep-table">
            <thead>
              <tr>
                <th scope="col">{result.field.title}</th>
                <th scope="col" className="num">{metricTitle}</th>
                {isCount && <th scope="col" className="num">{t('report.share')}</th>}
              </tr>
            </thead>
            <tbody>
              {result.rows.map((r, i) => (
                <tr key={`${r.key}-${i}`}>
                  <td className={r.key === null ? 'muted' : undefined}>{label(r)}</td>
                  <td className="num">{r.value === null ? '–' : format(r.value)}</td>
                  {isCount && <td className="num muted">{result.total && r.value ? `${number(Math.round((r.value / result.total) * 1000) / 10)} %` : '–'}</td>}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

function ListView({ result, className }: { result: ListResult; className: string }) {
  const { t, number, date } = useI18n();
  if (result.rows.length === 0) return <p className="muted rep-pad">{t('report.noData')}</p>;
  const cell = (kind: string, v: string | number | boolean | null) => {
    if (v === null || v === '') return <span className="muted">–</span>;
    if (typeof v === 'boolean') return v ? t('value.yes') : t('value.no');
    if (kind === 'date' && typeof v === 'number') return date(new Date(v * 1000).toISOString());
    if (typeof v === 'number') return number(v);
    return String(v);
  };
  return (
    <div className="rep-body">
      {result.total > result.rows.length && (
        <p className="muted small">{t('report.showing', { shown: number(result.rows.length), total: number(result.total) })}</p>
      )}
      <div className="rep-table-wrap">
        <table className="rep-table">
          <thead>
            <tr>
              {result.columns.map((c) => (
                <th key={c.name} scope="col" className={c.kind === 'number' ? 'num' : undefined}>
                  {c.title}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {result.rows.map((r) => (
              <tr key={r.id}>
                {result.columns.map((c, i) => (
                  <td key={c.name} className={c.kind === 'number' ? 'num' : undefined}>
                    {i === 0 ? <Link to={`/classes/${encodeURIComponent(className)}/${r.id}`}>{cell(c.kind, r.cells[c.name])}</Link> : cell(c.kind, r.cells[c.name])}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
