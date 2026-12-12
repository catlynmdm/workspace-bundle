import { registerDashboardWidget } from './registry';
import { TotalsWidget } from './widgets/TotalsWidget';
import { NewPerDayWidget } from './widgets/NewPerDayWidget';
import { WorkflowWidget } from './widgets/WorkflowWidget';
import { SourceWidget } from './widgets/SourceWidget';
import { QualityWidget } from './widgets/QualityWidget';
import { RecentWidget } from './widgets/RecentWidget';
import { ChannelsWidget } from './widgets/ChannelsWidget';

registerDashboardWidget('totals', { component: TotalsWidget, title: ({ t }) => t('dashboard.type.totals') });
registerDashboardWidget('new_per_day', { component: NewPerDayWidget, title: ({ t }) => t('dashboard.type.new_per_day') });
registerDashboardWidget('workflow', { component: WorkflowWidget, title: ({ t }) => t('dashboard.type.workflow') });
registerDashboardWidget('source', { component: SourceWidget, title: ({ t }) => t('dashboard.type.source') });
registerDashboardWidget('quality', { component: QualityWidget, title: ({ t }) => t('dashboard.type.quality') });
registerDashboardWidget('recent', { component: RecentWidget, title: ({ t }) => t('dashboard.type.recent') });
registerDashboardWidget('channels', { component: ChannelsWidget, title: ({ t }) => t('dashboard.type.channels') });
