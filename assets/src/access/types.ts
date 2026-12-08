export type ElementType = 'object' | 'asset' | 'document';

export interface WorkspaceRow {
  path: string;
  list: boolean;
  view: boolean;
  save?: boolean;
  publish: boolean;
  unpublish?: boolean;
  delete: boolean;
  rename: boolean;
  create: boolean;
  settings: boolean;
  versions: boolean;
  properties: boolean;
  lView?: string[];
  lEdit?: string[];
  layouts?: string[];
}

export type Workspaces = Record<ElementType, WorkspaceRow[]>;

/** Rights shared by users and roles; empty lists for classes, doc types and languages mean "no limit". */
export interface AccessState {
  permissions: string[];
  workspaces: Workspaces;
  classes: string[];
  docTypes: string[];
  perspectives: string[];
  translationLanguages: { view: string[]; edit: string[] };
}

export interface UserSummary {
  id: number;
  username: string;
  name: string;
  email: string;
  admin: boolean;
  active: boolean;
  roles: number[];
  lastLogin: string | null;
  twoFactor: boolean;
  /** a picture was uploaded; fetch it from /access/users/{id}/avatar */
  avatar?: boolean;
}

export interface UserDetail extends UserSummary {
  firstname: string;
  lastname: string;
  language: string;
  /** data languages the user works in; empty means all */
  contentLanguages: string[];
  twoFactorRequired: boolean;
  state: AccessState;
}

export interface RoleSummary {
  id: number;
  name: string;
  description: string;
  locked: boolean;
  users: number;
  permissions: number;
}

export interface RoleDetail extends RoleSummary {
  state: AccessState;
}

export interface PermissionDefinition {
  key: string;
  group: string;
  category: string;
  label: string;
}

export interface AccessMeta {
  permissions: PermissionDefinition[];
  roles: { id: number; name: string }[];
  languages: string[];
  uiLanguages: string[];
  classes: { id: string; name: string; title: string }[];
  layouts: { id: string; classId: string; name: string; main?: boolean }[];
  docTypes: { id: string; name: string }[];
  perspectives: string[];
  passwordPolicy: { min_length: number; uppercase: boolean; lowercase: boolean; digit: boolean; symbol: boolean };
  actor: { id: number; admin: boolean };
}

export interface Effective {
  admin: boolean;
  permissions: { key: string; source: string[] }[];
  workspaces: Record<ElementType, (WorkspaceRow & { source: string[] })[]>;
  classes: string[];
  docTypes: string[];
}

export interface AuditEntry {
  id: number;
  date: string;
  user: { id: number; name: string };
  action: 'create' | 'update' | 'delete' | 'reset_password' | 'reset_2fa';
  target: { type: 'user' | 'role'; id: number; name: string };
  changes: Record<string, unknown>;
}

export type UserInput = Partial<AccessState> & {
  username?: string;
  invite?: boolean;
  firstname?: string;
  lastname?: string;
  email?: string;
  language?: string;
  contentLanguages?: string[];
  admin?: boolean;
  active?: boolean;
  twoFactorRequired?: boolean;
  password?: string;
  roles?: number[];
};

export type RoleInput = Partial<AccessState> & { name?: string; description?: string; locked?: boolean; copyFrom?: number };
