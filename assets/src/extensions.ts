import * as React from 'react';
import { bootstrap } from './bootstrap';
import { registerFieldType, registerRenderer, getFieldTypeUi } from './fields/registry';
import { registerFilterWidget } from './filters/registry';
import { registerDetailExtension } from './detail/extensions';
import { registerDashboardWidget } from './dashboard/registry';
import { useI18n } from './i18n';
import { api } from './api/client';

/**
 * Public API for other bundles. A module listed in catlyn_workspace.frontend_extensions
 * runs before the app renders and reads everything from window.CatlynWorkspace, so it
 * shares this React copy instead of bundling its own.
 */
const publicApi = { React, api, useI18n, registerFieldType, getFieldTypeUi, registerRenderer, registerFilterWidget, registerDetailExtension, registerDashboardWidget };

declare global {
  interface Window {
    CatlynWorkspace: typeof publicApi;
  }
}

export async function loadExtensions(): Promise<void> {
  window.CatlynWorkspace = publicApi;
  for (const url of bootstrap.extensions ?? []) {
    try {
      await import(/* @vite-ignore */ url);
    } catch (e) {
      console.error(`Workspace extension ${url} failed to load`, e);
    }
  }
}
