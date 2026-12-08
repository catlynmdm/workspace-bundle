import type { ReactNode } from 'react';
import { render } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { I18nProvider } from '../i18n';
import type { FieldSchema } from '../api/types';

/** Renders with the providers every component expects. */
export function renderUi(ui: ReactNode, language = 'en') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const Wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={client}>
      <I18nProvider language={language}>{children}</I18nProvider>
    </QueryClientProvider>
  );
  return render(ui, { wrapper: Wrapper });
}

export function field(partial: Partial<FieldSchema> & Pick<FieldSchema, 'name' | 'type'>): FieldSchema {
  return {
    title: partial.name,
    localized: false,
    capabilities: { grid: true, sortable: true, filterable: true, editable: true },
    ...partial,
  };
}

/** fetch stub answering by path; unknown paths get a 404. */
export function stubApi(routes: Record<string, unknown>) {
  return async (input: RequestInfo | URL) => {
    const url = new URL(String(input), 'http://test');
    const body = routes[url.pathname];
    return new Response(JSON.stringify(body ?? { message: 'not found' }), {
      status: body === undefined ? 404 : 200,
      headers: { 'content-type': 'application/json' },
    });
  };
}
