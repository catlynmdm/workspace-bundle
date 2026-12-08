import { useState } from 'react';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import * as Dialog from '@radix-ui/react-dialog';
import type { SavedView, ViewList, ViewState } from '../api/types';
import { useRoles, useViewMutations } from '../api/hooks';
import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import { sameState } from '../listState';

interface Props {
  className: string;
  views: ViewList | undefined;
  activeId: number | null;
  current: ViewState;
  onApply: (view: SavedView | null) => void;
}

const can = (key: string) => !!bootstrap.user.permissions[key] || bootstrap.user.admin;

export function ViewsMenu({ className, views, activeId, current, onApply }: Props) {
  const { t } = useI18n();
  const m = useViewMutations(className);
  const [dialog, setDialog] = useState<null | { mode: 'create' | 'edit'; view?: SavedView }>(null);
  const [confirmDelete, setConfirmDelete] = useState<SavedView | null>(null);

  const list = views?.views ?? [];
  const active = list.find((v) => v.id === activeId) ?? null;
  const dirty = active ? !sameState(active.state, current) : Object.keys(current).length > 0;
  const mine = list.filter((v) => v.mine);
  const shared = list.filter((v) => !v.mine);

  const item = (v: SavedView) => (
    <Dropdown.Item key={v.id} className={`menu-item view-item${v.id === activeId ? ' is-current' : ''}`} onSelect={() => onApply(v)}>
      <span className="view-name">{v.name}</span>
      <span className="view-badges">
        {views?.userDefault === v.id && <span title={t('views.myDefault')}>★</span>}
        {v.classDefault && <span className="tag tag-xs">{t('views.classDefault')}</span>}
        {!v.mine && <span className="muted">{v.owner.name}</span>}
      </span>
    </Dropdown.Item>
  );

  return (
    <>
      <Dropdown.Root>
        <Dropdown.Trigger className="btn btn-sm view-trigger">
          <span className="muted">{t('views.view')}:</span> <strong>{active?.name ?? t('views.classLayout')}</strong>
          {dirty && <span className="dot" title={t('views.modified')} />}
          <span aria-hidden> ▾</span>
        </Dropdown.Trigger>
        <Dropdown.Portal>
          <Dropdown.Content className="menu menu-scroll" align="start" sideOffset={4}>
            <Dropdown.Item className={`menu-item${!active ? ' is-current' : ''}`} onSelect={() => onApply(null)}>
              {t('views.classLayout')}
            </Dropdown.Item>
            {mine.length > 0 && <Dropdown.Label className="menu-label">{t('views.mine')}</Dropdown.Label>}
            {mine.map(item)}
            {shared.length > 0 && <Dropdown.Label className="menu-label">{t('views.shared')}</Dropdown.Label>}
            {shared.map(item)}
            <Dropdown.Separator className="menu-sep" />
            {active?.canEdit && dirty && (
              <Dropdown.Item className="menu-item" onSelect={() => m.update.mutate({ id: active.id, state: current })}>
                {t('views.saveChanges', { name: active.name })}
              </Dropdown.Item>
            )}
            <Dropdown.Item className="menu-item" onSelect={() => setDialog({ mode: 'create' })}>
              {t('views.saveAs')}
            </Dropdown.Item>
            {active && (
              <Dropdown.Item
                className="menu-item"
                onSelect={() => m.setDefault.mutate(views?.userDefault === active.id ? null : active.id)}
              >
                {views?.userDefault === active.id ? t('views.unsetDefault') : t('views.setDefault')}
              </Dropdown.Item>
            )}
            {active?.canEdit && (
              <>
                <Dropdown.Item className="menu-item" onSelect={() => setDialog({ mode: 'edit', view: active })}>
                  {t('views.edit')}
                </Dropdown.Item>
                <Dropdown.Item className="menu-item menu-danger" onSelect={() => setConfirmDelete(active)}>
                  {t('views.delete')}
                </Dropdown.Item>
              </>
            )}
          </Dropdown.Content>
        </Dropdown.Portal>
      </Dropdown.Root>

      {dialog && (
        <ViewDialog
          mode={dialog.mode}
          view={dialog.view}
          onClose={() => setDialog(null)}
          onSubmit={async (input) => {
            if (dialog.mode === 'create') {
              const { view } = await m.create.mutateAsync({ ...input, state: current });
              onApply(view);
            } else if (dialog.view) {
              await m.update.mutateAsync({ id: dialog.view.id, ...input });
            }
            setDialog(null);
          }}
        />
      )}

      <Dialog.Root open={!!confirmDelete} onOpenChange={(o) => !o && setConfirmDelete(null)}>
        <Dialog.Portal>
          <Dialog.Overlay className="overlay" />
          <Dialog.Content className="dialog dialog-sm">
            <Dialog.Title className="dialog-title">{t('views.deleteTitle')}</Dialog.Title>
            <Dialog.Description className="muted">{t('views.deleteText', { name: confirmDelete?.name ?? '' })}</Dialog.Description>
            <div className="dialog-actions">
              <Dialog.Close className="btn">{t('common.cancel')}</Dialog.Close>
              <button
                type="button"
                className="btn btn-danger"
                onClick={async () => {
                  await m.remove.mutateAsync(confirmDelete!.id);
                  setConfirmDelete(null);
                  onApply(null);
                }}
              >
                {t('views.delete')}
              </button>
            </div>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
    </>
  );
}

function ViewDialog({
  mode,
  view,
  onClose,
  onSubmit,
}: {
  mode: 'create' | 'edit';
  view?: SavedView;
  onClose: () => void;
  onSubmit: (input: { name: string; sharedRoles?: number[]; classDefault?: boolean }) => Promise<void>;
}) {
  const { t } = useI18n();
  const canShare = can('catlyn_workspace_manage_shared_views');
  const canPublish = can('catlyn_workspace_configure_classes');
  const roles = useRoles(canShare);
  const [name, setName] = useState(view?.name ?? '');
  const [shared, setShared] = useState<number[]>(view?.sharedRoles ?? []);
  const [classDefault, setClassDefault] = useState(view?.classDefault ?? false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await onSubmit({
        name: name.trim(),
        ...(canShare ? { sharedRoles: shared } : {}),
        ...(canPublish ? { classDefault } : {}),
      });
    } catch (err) {
      setError((err as Error).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog">
          <Dialog.Title className="dialog-title">{mode === 'create' ? t('views.saveAs') : t('views.edit')}</Dialog.Title>
          <Dialog.Description className="muted">{t('views.dialogHint')}</Dialog.Description>
          <form onSubmit={submit} className="stack">
            <label className="field">
              <span>{t('views.name')}</span>
              <input className="input" autoFocus required maxLength={190} value={name} onChange={(e) => setName(e.target.value)} />
            </label>
            {canShare && (
              <fieldset className="field">
                <legend>{t('views.shareWith')}</legend>
                {roles.data?.length ? (
                  <div className="checklist-items">
                    {roles.data.map((r) => (
                      <label key={r.id} className="check">
                        <input
                          type="checkbox"
                          checked={shared.includes(r.id)}
                          onChange={() => setShared((s) => (s.includes(r.id) ? s.filter((x) => x !== r.id) : [...s, r.id]))}
                        />
                        <span>{r.name}</span>
                      </label>
                    ))}
                  </div>
                ) : (
                  <span className="muted">{t('views.noRoles')}</span>
                )}
              </fieldset>
            )}
            {canPublish && (
              <label className="check">
                <input type="checkbox" checked={classDefault} onChange={(e) => setClassDefault(e.target.checked)} />
                <span>{t('views.publishDefault')}</span>
              </label>
            )}
            {error && <div className="form-error">{error}</div>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={onClose}>
                {t('common.cancel')}
              </button>
              <button type="submit" className="btn btn-primary" disabled={busy || !name.trim()}>
                {t('common.save')}
              </button>
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
