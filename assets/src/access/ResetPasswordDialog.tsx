import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useResetPassword } from './api';
import { useAccessText } from './text';
import type { UserSummary } from './types';

export function ResetPasswordDialog({ user, onClose }: { user: UserSummary; onClose: () => void }) {
  const { a } = useAccessText();
  const reset = useResetPassword();
  const [mode, setMode] = useState<'email' | 'temporary'>(user.email ? 'email' : 'temporary');
  const [copied, setCopied] = useState(false);
  const name = user.name || user.username;
  const result = reset.data;

  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{a('reset.title', { name })}</Dialog.Title>
          {result?.password ? (
            <div className="stack">
              <label className="field">
                <span>{a('reset.newPassword')}</span>
                <span className="inline">
                  <input className="input mono grow" readOnly value={result.password} onFocus={(e) => e.target.select()} />
                  <button type="button" className="btn" onClick={() => navigator.clipboard?.writeText(result.password!).then(() => setCopied(true))}>
                    {copied ? a('reset.copied') : a('reset.copy')}
                  </button>
                </span>
              </label>
              <p className="muted small">{a('reset.temporaryHint')}</p>
            </div>
          ) : result ? (
            <p className={result.sent ? 'notice' : 'form-error'} role="status">
              {result.sent ? a('reset.sent', { email: user.email }) : a('reset.notSent')}
            </p>
          ) : (
            <fieldset className="acc-choices">
              <label className="acc-choice">
                <input type="radio" name="mode" checked={mode === 'email'} disabled={!user.email} onChange={() => setMode('email')} />
                <span>
                  <strong>{a('reset.email')}</strong>
                  <span className="muted small">{user.email ? a('reset.emailHint', { email: user.email }) : a('reset.noEmail')}</span>
                </span>
              </label>
              <label className="acc-choice">
                <input type="radio" name="mode" checked={mode === 'temporary'} onChange={() => setMode('temporary')} />
                <span>
                  <strong>{a('reset.temporary')}</strong>
                  <span className="muted small">{a('reset.temporaryHint')}</span>
                </span>
              </label>
            </fieldset>
          )}
          {reset.isError && <div className="form-error" role="alert">{reset.error.message}</div>}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{result ? a('common.close') : a('common.cancel')}</button>
            {!result && (
              <button type="button" className="btn btn-primary" disabled={reset.isPending} onClick={() => reset.mutate({ id: user.id, mode })}>
                {a('reset.action')}
              </button>
            )}
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
