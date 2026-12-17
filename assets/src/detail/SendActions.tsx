import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { bootstrap, type ObjectAction } from '../bootstrap';
import { useI18n } from '../i18n';
import { useToast } from '../access/ui';
import { Icon } from '../layout/icons';

/** The configured actions (catlyn_workspace.object_actions) that apply to this class. */
export const objectActionsFor = (className: string): ObjectAction[] =>
  (bootstrap.objectActions ?? []).filter((a) => a.classes.length === 0 || a.classes.includes(className));

/**
 * "Send to …" buttons on the object page. Each posts the object to the path its configuration
 * names; in a public demo the button only explains that sending is not available there.
 */
export function SendActions({ className, objectId, disabled }: { className: string; objectId: number; disabled?: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [demo, setDemo] = useState<ObjectAction | null>(null);
  const actions = objectActionsFor(className);
  if (actions.length === 0) return null;

  const send = async (action: ObjectAction) => {
    if (action.demo || !action.url) {
      setDemo(action);
      return;
    }
    setBusy(action.id);
    try {
      const response = await fetch(action.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'x-catlyn-csrf-token': bootstrap.csrfToken,
        },
        body: JSON.stringify({ className, id: objectId }),
      });
      const body = response.headers.get('content-type')?.includes('json') ? await response.json() : null;
      const message = typeof body?.message === 'string' ? body.message : null;
      if (!response.ok) throw new Error(message ?? '');
      toast.show(message ?? t('objectAction.sent', { target: action.target }));
    } catch (e) {
      toast.show((e as Error).message || t('objectAction.failed', { target: action.target }), true);
    } finally {
      setBusy(null);
    }
  };

  return (
    <>
      {actions.map((a) => (
        <button key={a.id} type="button" className="btn" disabled={disabled || busy !== null} onClick={() => send(a)}>
          {a.icon ? <img src={a.icon} alt="" width={16} height={16} /> : <Icon name="upload" size={15} />}
          {busy === a.id ? t('objectAction.sending') : (a.label ?? t('objectAction.sendTo', { target: a.target }))}
        </button>
      ))}
      <Dialog.Root open={demo !== null} onOpenChange={(open) => !open && setDemo(null)}>
        <Dialog.Portal>
          <Dialog.Overlay className="overlay" />
          <Dialog.Content className="dialog dialog-sm">
            <Dialog.Title className="dialog-title">{t('objectAction.demoTitle')}</Dialog.Title>
            <Dialog.Description className="muted">{t('objectAction.demoText', { target: demo?.target ?? '' })}</Dialog.Description>
            <div className="dialog-actions">
              <Dialog.Close className="btn">{t('common.close')}</Dialog.Close>
              {bootstrap.demoContactUrl && (
                <a className="btn btn-primary" href={bootstrap.demoContactUrl} target="_blank" rel="noreferrer">{t('demo.request')}</a>
              )}
            </div>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
      {toast.node}
    </>
  );
}
