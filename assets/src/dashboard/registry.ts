import type { ComponentType } from 'react';
import type { DashboardWidget } from '../api/types';
import type { I18n } from '../i18n';

export interface WidgetProps {
  widget: DashboardWidget;
  locale: string;
  channel: string | null;
  /** Lets a widget store its own options, e.g. a chart/table toggle. */
  onOptionsChange: (options: Record<string, unknown>) => void;
}

export interface WidgetDefinition {
  component: ComponentType<WidgetProps>;
  title: (i18n: I18n) => string;
  /** Optional per-type settings shown in the widget's settings popover. */
  settings?: ComponentType<WidgetProps>;
}

const widgets = new Map<string, WidgetDefinition>();

/** Frontend half of a widget; the type name matches the backend provider's name(). */
export function registerDashboardWidget(type: string, definition: WidgetDefinition): void {
  widgets.set(type, definition);
}

export function getDashboardWidget(type: string): WidgetDefinition | undefined {
  return widgets.get(type);
}
