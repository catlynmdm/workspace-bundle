import { bootstrap } from '../bootstrap';

export const canBulkEdit = () => bootstrap.user.admin || !!bootstrap.user.permissions.catlyn_workspace_bulk_edit;
export const canExport = () => bootstrap.user.admin || !!bootstrap.user.permissions.catlyn_workspace_export;
