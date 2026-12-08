import type { ReactNode } from 'react';
import type { UseQueryResult } from '@tanstack/react-query';
import { useI18n } from '../../i18n';
import { ApiError } from '../../api/client';

/** Skeleton while loading, a short message on error, otherwise the widget body. */
export function WidgetState<T>({ query, children }: { query: UseQueryResult<T>; children: (data: T) => ReactNode }) {
  const { t } = useI18n();
  if (query.isLoading) return <div className="widget-skeleton" aria-busy="true" />;
  if (query.isError || !query.data) {
    const message = query.error instanceof ApiError ? query.error.message : t('list.error');
    return (
      <div className="widget-error">
        {message}{' '}
        <button type="button" className="btn-link" onClick={() => query.refetch()}>
          {t('list.retry')}
        </button>
      </div>
    );
  }
  return <>{children(query.data)}</>;
}

export const iso = (seconds: number) => new Date(seconds * 1000).toISOString();
