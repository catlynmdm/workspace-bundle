import { useI18n } from '../i18n';

export function ErrorState({ message, onRetry }: { message?: string; onRetry?: () => void }) {
  const { t } = useI18n();
  return (
    <div className="state state-error" role="alert">
      <strong>{t('list.error')}</strong>
      {message && <span className="muted">{message}</span>}
      {onRetry && (
        <button className="btn" onClick={onRetry}>
          {t('list.retry')}
        </button>
      )}
    </div>
  );
}

export function EmptyState({ text }: { text: string }) {
  return <div className="state">{text}</div>;
}
