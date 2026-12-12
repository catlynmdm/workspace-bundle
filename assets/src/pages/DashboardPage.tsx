import { Icon } from '../layout/icons';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import { useQueryClient } from '@tanstack/react-query';
import { useClasses, useDashboard, useSaveDashboard } from '../api/hooks';
import type { DashboardLayout, DashboardWidget } from '../api/types';
import { useI18n } from '../i18n';
import { ErrorState } from '../components/States';
import { useChannelParam, useDataLocale } from '../useDataLocale';
import { getDashboardWidget } from '../dashboard/registry';
import { WidgetFrame } from '../dashboard/WidgetFrame';
import { DashboardHero } from '../dashboard/DashboardHero';

/** Widget grid; every change is saved for the current user straight away. */
export function DashboardPage() {
  const i18n = useI18n();
  const { t } = i18n;
  const qc = useQueryClient();
  const dashboard = useDashboard();
  const classes = useClasses();
  const save = useSaveDashboard();
  const [locale] = useDataLocale();
  const [channel] = useChannelParam();

  const layout = dashboard.data;
  const widgets = layout?.widgets ?? [];
  const types = layout?.types ?? [];

  const commit = (next: DashboardWidget[]) => {
    qc.setQueryData<DashboardLayout>(['dashboard'], (old) => (old ? { ...old, widgets: next, custom: true } : old));
    save.mutate(next);
  };

  const add = (type: string) => {
    const meta = types.find((tp) => tp.type === type);
    const biggest = [...(classes.data ?? [])].sort((a, b) => b.count - a.count)[0]?.name ?? null;
    commit([
      ...widgets,
      {
        id: `${type}-${Date.now().toString(36)}`,
        type,
        title: null,
        class: meta?.class === false ? null : widgets.find((w) => w.class)?.class ?? biggest,
        range: '30d',
        from: null,
        to: null,
        size: (meta?.size ?? 1) as 1 | 2 | 3,
        options: { ...meta?.options },
      },
    ]);
  };

  // the hero talks about the class the dashboard is mostly about
  const mainName = widgets.find((w) => w.class)?.class;
  const main = classes.data?.find((c) => c.name === mainName) ?? [...(classes.data ?? [])].sort((a, b) => b.count - a.count)[0];

  const move = (index: number, delta: number) => {
    const next = [...widgets];
    const [item] = next.splice(index, 1);
    next.splice(index + delta, 0, item);
    commit(next);
  };

  return (
    <div className="page page-dashboard">
      {main && <DashboardHero cls={main} locale={locale} channel={channel} />}

      <div className="page-head dash-head">
        <div>
          <h2>{t('dashboard.title')}</h2>
          <p className="muted">{t('dashboard.subtitle')}</p>
        </div>
        <div className="page-actions">
          {layout?.custom && (
            <button type="button" className="btn" disabled={save.isPending} onClick={() => save.mutate(null)}>
              {t('dashboard.reset')}
            </button>
          )}
          <Dropdown.Root>
            <Dropdown.Trigger className="btn" disabled={!types.length}>
              <Icon name="plus" size={16} /> {t('dashboard.add')}
            </Dropdown.Trigger>
            <Dropdown.Portal>
              <Dropdown.Content className="menu" align="end" sideOffset={6}>
                {types.map((tp) => (
                  <Dropdown.Item key={tp.type} className="menu-item" onSelect={() => add(tp.type)}>
                    {getDashboardWidget(tp.type)?.title(i18n) ?? tp.type}
                  </Dropdown.Item>
                ))}
              </Dropdown.Content>
            </Dropdown.Portal>
          </Dropdown.Root>
        </div>
      </div>

      {dashboard.isError && <ErrorState onRetry={() => dashboard.refetch()} />}
      {save.isError && <div className="form-error">{t('dashboard.saveFailed')}</div>}
      {dashboard.isLoading && (
        <div className="dash-grid">
          {[3, 2, 1].map((size) => (
            <div key={size} className="widget" data-size={size}>
              <div className="widget-skeleton" />
            </div>
          ))}
        </div>
      )}
      {layout && !widgets.length && <p className="muted">{t('dashboard.emptyLayout')}</p>}

      <div className="dash-grid">
        {widgets.map((w, i) => (
          <WidgetFrame
            key={w.id}
            widget={w}
            type={types.find((tp) => tp.type === w.type)}
            classes={classes.data ?? []}
            locale={locale}
            channel={channel}
            index={i}
            count={widgets.length}
            onChange={(next) => commit(widgets.map((x) => (x.id === w.id ? next : x)))}
            onMove={(delta) => move(i, delta)}
            onRemove={() => commit(widgets.filter((x) => x.id !== w.id))}
          />
        ))}
      </div>
    </div>
  );
}
