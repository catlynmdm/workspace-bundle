import { useState, type ReactNode } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useI18n } from '../i18n';

interface Props {
  open: boolean;
  title: string;
  children?: ReactNode;
  confirm: string;
  /** Shows a comment box; required when "required". */
  note?: 'optional' | 'required';
  busy?: boolean;
  error?: string | null;
  onConfirm: (note: string) => void;
  onClose: () => void;
}

/** Confirmation for actions on many objects, with an optional comment. */
export function ActionDialog({ open, title, children, confirm, note, busy, error, onConfirm, onClose }: Props) {
  const { t } = useI18n();
  const [text, setText] = useState('');
  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{title}</Dialog.Title>
          {children}
          {note && (
            <label className="field">
              <span>
                {t('workflow.comment')}
                {note === 'required' ? ' *' : ''}
              </span>
              <textarea className="input textarea" rows={3} value={text} onChange={(e) => setText(e.target.value)} />
            </label>
          )}
          {error && <div className="form-error">{error}</div>}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>
              {t('common.cancel')}
            </button>
            <button type="button" className="btn btn-primary" disabled={busy || (note === 'required' && !text.trim())} onClick={() => onConfirm(text)}>
              {confirm}
            </button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
