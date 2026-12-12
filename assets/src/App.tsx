import { lazy, StrictMode, type ComponentType } from 'react';
import type { Root } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import * as Tooltip from '@radix-ui/react-tooltip';
import { BrowserRouter, Route, Routes } from 'react-router';
import { bootstrap } from './bootstrap';
import { I18nProvider } from './i18n';
import { AppShell } from './layout/AppShell';
import { DashboardPage } from './pages/DashboardPage';
import { ObjectListPage } from './pages/ObjectListPage';
import { ObjectDetailPage } from './pages/ObjectDetailPage';
import { loadExtensions } from './extensions';
import './filters/widgets';
import './filters/inline';
import './fields/types';
import './fields/detail';
import './fields/containers';
import './dashboard/builtin';
import './design/shell.css';
import './design/list.css';
import './design/detail.css';

/** A page in a chunk of its own, loaded the first time its route opens. */
function page<M extends Record<K, ComponentType<any>>, K extends keyof M>(load: () => Promise<M>, name: K) {
  return lazy(() => load().then((m) => ({ default: m[name] })));
}

const SettingsPage = page(() => import('./settings/SettingsPage'), 'SettingsPage');
const AccountPage = page(() => import('./settings/AccountPage'), 'AccountPage');
const ClassSettingsPage = page(() => import('./settings/ClassSettingsPage'), 'ClassSettingsPage');
const UsersPage = page(() => import('./access/UsersPage'), 'UsersPage');
const RolesPage = page(() => import('./access/RolesPage'), 'RolesPage');
const ClassListPage = page(() => import('./classes/ClassListPage'), 'ClassListPage');
const DefinitionListPage = page(() => import('./classes/DefinitionPages'), 'DefinitionListPage');
const DefinitionEditorPage = page(() => import('./classes/DefinitionPages'), 'DefinitionEditorPage');
const StoresPage = page(() => import('./classes/StoresPage'), 'StoresPage');
const SelectOptionsListPage = page(() => import('./classes/SelectOptionsPage'), 'SelectOptionsListPage');
const SelectOptionsEditorPage = page(() => import('./classes/SelectOptionsPage'), 'SelectOptionsEditorPage');
const ClassEditorPage = page(() => import('./classes/ClassEditorPage'), 'ClassEditorPage');
const ReportsPage = page(() => import('./reports/ReportsPage'), 'ReportsPage');
const AppsPage = page(() => import('./apps/AppsPage'), 'AppsPage');
const AppOpenPage = page(() => import('./apps/AppOpenPage'), 'AppOpenPage');
const AssetsPage = page(() => import('./dam/AssetsPage'), 'AssetsPage');
const AssetDetailPage = page(() => import('./dam/AssetDetailPage'), 'AssetDetailPage');
const UploadPage = page(() => import('./dam/UploadPage'), 'UploadPage');
const MetadataFieldsPage = page(() => import('./dam/MetadataFieldsPage'), 'MetadataFieldsPage');

const queryClient = new QueryClient({
  defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } },
});

/** The signed-in workspace; extensions register their field types before the first render. */
export async function renderApp(root: Root) {
  await loadExtensions();
  root.render(
    <StrictMode>
      <QueryClientProvider client={queryClient}>
        <I18nProvider language={bootstrap.user!.language}>
          {/* one provider for every tooltip, so a page needs no own provider for them to work */}
          <Tooltip.Provider delayDuration={300}>
          <BrowserRouter basename={bootstrap.basePath}>
            <Routes>
              <Route element={<AppShell />}>
                <Route index element={<DashboardPage />} />
                <Route path="classes/:className" element={<ObjectListPage />} />
                <Route path="classes/:className/new" element={<ObjectDetailPage mode="create" />} />
                <Route path="classes/:className/:id" element={<ObjectDetailPage mode="view" />} />
                <Route path="classes/:className/:id/edit" element={<ObjectDetailPage mode="edit" />} />
                <Route path="account" element={<AccountPage />} />
                <Route path="settings" element={<SettingsPage />} />
                <Route path="settings/classes/:className" element={<ClassSettingsPage />} />
                <Route path="users" element={<UsersPage />} />
                <Route path="roles" element={<RolesPage />} />
                <Route path="class-editor" element={<ClassListPage />} />
                <Route path="class-editor/fieldcollections" element={<DefinitionListPage kind="fieldcollections" />} />
                <Route path="class-editor/fieldcollections/:key" element={<DefinitionEditorPage kind="fieldcollections" />} />
                <Route path="class-editor/objectbricks" element={<DefinitionListPage kind="objectbricks" />} />
                <Route path="class-editor/objectbricks/:key" element={<DefinitionEditorPage kind="objectbricks" />} />
                <Route path="class-editor/stores" element={<StoresPage />} />
                <Route path="class-editor/selectoptions" element={<SelectOptionsListPage />} />
                <Route path="class-editor/selectoptions/:id" element={<SelectOptionsEditorPage />} />
                <Route path="class-editor/:id" element={<ClassEditorPage />} />
                <Route path="reports" element={<ReportsPage />} />
                <Route path="reports/:id" element={<ReportsPage />} />
                <Route path="assets" element={<AssetsPage />} />
                <Route path="assets/upload" element={<UploadPage />} />
                <Route path="assets/fields" element={<MetadataFieldsPage />} />
                <Route path="assets/:id" element={<AssetDetailPage />} />
                <Route path="apps" element={<AppsPage />} />
                <Route path="apps/open/:id" element={<AppOpenPage />} />
                <Route path="*" element={<DashboardPage />} />
              </Route>
            </Routes>
          </BrowserRouter>
          </Tooltip.Provider>
        </I18nProvider>
      </QueryClientProvider>
    </StrictMode>,
  );
}
