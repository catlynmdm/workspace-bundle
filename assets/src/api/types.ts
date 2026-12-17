export interface ClassSummary {
  id: string;
  name: string;
  title: string;
  icon: string | null;
  count: number;
}

export interface FieldCapabilities {
  grid: boolean;
  sortable: boolean;
  filterable: boolean;
  editable: boolean;
  searchable?: boolean;
  /** False for container fields, whose values are not edited in bulk. */
  bulkEditable?: boolean;
}

export type FilterWidget = 'text' | 'range' | 'select' | 'multiselect' | 'boolean' | 'daterange' | 'relation' | 'presence' | 'user';

/** Value of one active filter; the shape depends on the widget. */
export interface FilterValue {
  op?: 'contains' | 'eq' | 'starts' | 'empty' | 'notEmpty';
  value?: string;
  values?: (string | number)[];
  min?: number | string;
  max?: number | string;
  is?: 'yes' | 'no' | 'empty';
  from?: string;
  to?: string;
  preset?: string;
}

export type FilterState = Record<string, FilterValue>;

export interface FilterConfig {
  field: string;
  widget: FilterWidget;
  label?: string;
  placeholder?: string;
  more?: boolean;
}

export interface FieldOption {
  value: string;
  label: string;
  color?: string | null;
}

export interface FieldSchema {
  name: string;
  type: string;
  title: string;
  tooltip?: string | null;
  mandatory?: boolean;
  localized: boolean;
  noteditable?: boolean;
  invisible?: boolean;
  width?: number | string | null;
  supported?: boolean;
  system?: boolean;
  /** Set on filterFields: the container (and item type) the field sits in. */
  nested?: boolean;
  group?: string;
  capabilities: FieldCapabilities;
  filterWidgets?: FilterWidget[];
  relation?: { objects: boolean; assets: boolean; documents: boolean; classes: string[] };
  config?: {
    options?: FieldOption[];
    withTime?: boolean;
    integer?: boolean;
    decimalPrecision?: number | null;
    triState?: boolean;
    labels?: { yes?: string | null; no?: string | null; empty?: string | null };
    multiple?: boolean;
    objectsOnly?: boolean;
    units?: FieldOption[];
    maxLength?: number | null;
    multiline?: boolean;
    [key: string]: unknown;
  };
}

export interface LayoutNode {
  kind: string;
  name?: string;
  title?: string | null;
  icon?: string | null;
  field?: string;
  html?: string;
  children?: LayoutNode[];
}

export interface ClassSchema {
  class: { id: string; name: string; title: string; icon: string | null; hasLocalizedFields: boolean };
  locales: string[];
  fields: Record<string, FieldSchema>;
  systemFields: Record<string, FieldSchema>;
  /** Fields inside bricks, collections and the classification store, keyed by path. Filter only. */
  filterFields?: Record<string, FieldSchema>;
  layout: LayoutNode[];
}

export interface GridColumnConfig {
  field: string;
  group?: string;
  label?: string;
  width?: number;
  sortable?: boolean;
  pinned?: 'left' | 'right';
  renderer?: string;
  /** Field shown as a second, smaller line under the value. */
  sub?: string;
}

export interface ClassConfig {
  isDefault: boolean;
  filters: FilterConfig[];
  search: { fields: string[]; global?: boolean };
  /** False hides the class from the sidebar. */
  menu?: boolean;
  detail: { header?: { badges: string[]; meta: string[] }; sections: DetailSectionConfig[] };
  grid: {
    pageSize: number;
    titleField: string | null;
    identifierField: string | null;
    groups: { id: string; label: string }[];
    columns: GridColumnConfig[];
    defaultSort?: { field: string; direction: 'asc' | 'desc' };
  };
}

export interface AssetRef {
  id: number;
  filename: string;
  path: string;
  thumbnail: string | null;
}

export interface ListingItem {
  id: number;
  key: string;
  path: string;
  published: boolean;
  modificationDate: number;
  values: Record<string, unknown>;
}

export interface ListingResult {
  total: number;
  page: number;
  pageSize: number;
  locale: string;
  fields: string[];
  items: ListingItem[];
}

export interface RelationRef {
  type: string;
  id: number;
  label: string;
  path: string | null;
  /** Objects only: enough to link to their detail page and show their state. */
  className?: string;
  identifier?: string;
  published?: boolean;
}

export interface RelationOption {
  id: number;
  label: string;
  path: string;
  depth: number;
}

export interface ViewState {
  columns?: string[];
  filters?: FilterState;
  sort?: string;
  pageSize?: number;
  q?: string;
}

export interface SavedView {
  id: number;
  name: string;
  state: ViewState;
  owner: { id: number; name: string };
  mine: boolean;
  sharedRoles: number[];
  classDefault: boolean;
  canEdit: boolean;
  modificationDate: number;
}

export interface ViewList {
  views: SavedView[];
  userDefault: number | null;
  defaultViewId: number | null;
}

export interface FieldAccess {
  view: boolean;
  edit: boolean;
  reason: 'unsupported' | 'permission' | 'readonly' | 'language' | null;
}

export interface DetailField extends FieldSchema {
  access: FieldAccess;
}

export interface DetailAsset {
  id: number;
  type: string;
  filename: string;
  path: string;
  size: number;
  mimetype: string;
  thumbnail: string | null;
  width?: number;
  height?: number;
}

export interface DetailPayload {
  object: {
    id: number | null;
    key: string;
    path: string;
    fullPath: string | null;
    parentId: number;
    published: boolean;
    creationDate: number | null;
    modificationDate: number | null;
    modifiedBy: string | null;
    /** when the live data was last published, from the newest public version */
    publishedDate?: number | null;
    owner?: string | null;
    versionCount: number;
    classId: string;
    className: string;
  };
  locale: string;
  permissions: Record<'view' | 'save' | 'publish' | 'unpublish' | 'delete' | 'versions' | 'rename', boolean>;
  layouts: { id: string; name: string }[];
  layoutId: string;
  layout: LayoutNode[];
  fields: Record<string, DetailField>;
  values: Record<string, unknown>;
  header: {
    title: string;
    titleField: string | null;
    identifier: string | null;
    identifierField: string | null;
    thumbnail: DetailAsset | null;
  };
  extensions: unknown[];
  parent?: { id: number; path: string };
}

export interface DetailSectionConfig {
  id: string;
  title?: string;
  hidden?: boolean;
  columns?: 1 | 2;
  /** One tab per field instead of stacked fields. */
  display?: 'tabs';
}

export interface Channel {
  code: string;
  name: string;
  /** The name in the interface language, for display. */
  label?: string;
  icon: string | null;
  /** Configured locales; empty means every locale. */
  locales: string[];
  activeLocales: string[];
}

export interface CompletenessScore {
  channel: string;
  locale: string;
  score: number;
  missing: string[];
}

export interface ObjectCompleteness {
  channels: Channel[];
  scores: CompletenessScore[];
  hasRules: boolean;
}

export interface CompletenessRule {
  channel: string;
  /** "*" applies to every locale without its own rule. */
  locale: string;
  fields: { field: string; weight: number }[];
}

export interface WorkflowPlace {
  place: string;
  label: string;
  title: string | null;
  color: string | null;
  active: boolean;
}

export interface WorkflowTransition {
  name: string;
  label: string;
  to: string[];
  commentRequired: boolean;
  commentEnabled: boolean;
}

export interface WorkflowInfo {
  name: string;
  label: string;
  places: WorkflowPlace[];
  transitions: WorkflowTransition[];
  note?: { text: string; title: string; user: string | null; date: number } | null;
}

export interface VersionEntry {
  id: number;
  date: number;
  user: string | null;
  note: string | null;
  public: boolean;
  autoSave: boolean;
  versionCount: number;
}

export interface VersionChange {
  field: string;
  locale: string | null;
  from: unknown;
  to: unknown;
}

export type JobStatus = 'queued' | 'running' | 'done' | 'failed' | 'cancelled';

export interface Job {
  id: number;
  type: string;
  label: string;
  status: JobStatus;
  total: number;
  processed: number;
  failed: number;
  payload: { className: string; options: Record<string, unknown> };
  errors: { id: number; message: string }[];
  file: string | null;
  message: string | null;
  created: number;
  finished: number | null;
}

/** Chosen rows, or everything matching the list state. */
export type JobSelection =
  | { ids: number[] }
  | { all: true; filters?: FilterState; q?: string; locale: string; channel?: string; sort?: string };

export interface ClassWorkflow {
  name: string;
  label: string;
  transitions: { name: string; label: string; commentRequired: boolean }[];
}

export type DashboardRange = 'today' | '7d' | '30d' | '90d' | 'all' | 'custom';

/** One widget on a user's dashboard. */
export interface DashboardWidget {
  id: string;
  type: string;
  title: string | null;
  class: string | null;
  range: DashboardRange;
  from: string | null;
  to: string | null;
  size: 1 | 2 | 3;
  options: Record<string, unknown>;
}

/** A widget type the backend can serve. */
export interface DashboardWidgetType {
  type: string;
  size: number;
  class: boolean;
  options: Record<string, unknown>;
}

export interface DashboardLayout {
  types: DashboardWidgetType[];
  widgets: DashboardWidget[];
  custom: boolean;
}
