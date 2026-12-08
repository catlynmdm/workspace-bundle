/** A layout or data node as the classic class export writes it. */
export interface DefNode {
  datatype: 'layout' | 'data';
  fieldtype: string;
  name?: string | null;
  title?: string | null;
  children?: DefNode[];
  [key: string]: unknown;
}

/** DefNode in the editor: with a stable id and, for saved data fields, the name it was saved under. */
export interface EditNode extends DefNode {
  _id: string;
  _origin?: string;
  children?: EditNode[];
}

export interface ClassDocument {
  id: string;
  name: string;
  title?: string | null;
  description?: string | null;
  group?: string | null;
  icon?: string | null;
  modificationDate?: number;
  layoutDefinitions: DefNode;
  [key: string]: unknown;
}

export interface TypeInfo {
  kind: 'data' | 'layout';
  type: string;
  group: string;
  container: boolean;
  /** Where the type may be placed: object, objectbrick, fieldcollection, classificationstore. */
  allowIn: string[];
  defaults: Record<string, unknown>;
  /** Same icon as in the classic class editor. */
  icon?: string | null;
}

export interface ClassSummary {
  id: string;
  name: string;
  title: string;
  group: string;
  icon: string | null;
  fields: number;
  objects: number;
  modificationDate: number;
  writable: boolean;
}

export interface ClassDiff {
  settings: { key: string; from: unknown; to: unknown }[];
  added: { name: string; type: string; localized: boolean }[];
  removed: { name: string; type: string }[];
  renamed: { from: string; to: string; type: string }[];
  changed: { name: string; keys: string[]; from?: string; to?: string }[];
  moved: { name: string; from: string; to: string }[];
  layoutChanged: boolean;
  dataLoss: string[];
  empty: boolean;
}

export interface Backup {
  id: number;
  date: string;
  user: string | null;
  reason: 'save' | 'import' | 'restore' | 'delete';
  name: string;
}

export interface CustomLayoutSummary {
  id: string;
  name: string;
  description: string;
  default: boolean;
  modificationDate: number;
  writable: boolean;
}

export interface CustomLayoutDoc extends CustomLayoutSummary {
  layoutDefinitions: DefNode;
}
