import { useState, type CSSProperties } from 'react';
import * as Dropdown from '@radix-ui/react-dropdown-menu';
import * as Dialog from '@radix-ui/react-dialog';
import { useApplyTransition } from '../api/hooks';
import type { WorkflowInfo, WorkflowTransition } from '../api/types';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { StatusBadge } from '../fields/types';

/** The workflow button: current status on top, then the transitions open right now. */
export function WorkflowMenu({
  objectId,
  workflows,
  disabled,
  onHistory,
}: {
  objectId: number;
  workflows: WorkflowInfo[];
  disabled?: boolean;
  onHistory?: () => void;
}) {
  const { t } = useI18n();
  const apply = useApplyTransition(objectId);
  const [pending, setPending] = useState<{ workflow: string; transition: WorkflowTransition } | null>(null);
  const [note, setNote] = useState('');
  const transitions = workflows.flatMap((w) => w.transitions.map((tr) => ({ workflow: w, transition: tr })));
  const placeOf = (w: WorkflowInfo, place: string) => w.places.find((p) => p.place === place);
  const current = workflows.flatMap((w) => w.places.filter((p) => p.active));

  const run = (workflow: string, transition: WorkflowTransition, withNote = '') =>
    apply.mutateAsync({ workflow, transition: transition.name, note: withNote }).then(() => {
      setPending(null);
      setNote('');
    });

  return (
    <>
      <Dropdown.Root>
        <Dropdown.Trigger className="wf-trigger" disabled={disabled || apply.isPending} title={disabled ? t('detail.saveFirst') : undefined}>
          <span className="wf-trigger-label">{t('workflow.status')}</span>
          {current.length ? (
            current.map((p) => (
              <span key={p.place} className="wf-trigger-place" style={p.color ? ({ '--status': p.color } as CSSProperties) : undefined}>
                <span className="status-dot" aria-hidden />
                {p.label}
              </span>
            ))
          ) : (
            <span className="wf-trigger-place">{t('workflow.actions')}</span>
          )}
          <Icon name="chevronDown" size={14} className="wf-trigger-caret" />
        </Dropdown.Trigger>
        <Dropdown.Portal>
          <Dropdown.Content className="menu workflow-menu" align="end" sideOffset={6}>
            {workflows.map((w) => (
              <div key={w.name} className="workflow-menu-head">
                <span className="wf-head-label">{workflows.length > 1 ? w.label : t('workflow.current')}</span>
                {w.places
                  .filter((p) => p.active)
                  .map((p) => (
                    <StatusBadge key={p.place} label={p.label} color={p.color} />
                  ))}
              </div>
            ))}
            {transitions.length > 0 && <div className="menu-head">{t('workflow.transitions')}</div>}
            {transitions.map(({ workflow, transition }) => (
              <Dropdown.Item
                key={`${workflow.name}-${transition.name}`}
                className="menu-item wf-item"
                onSelect={() =>
                  transition.commentEnabled || transition.commentRequired ? setPending({ workflow: workflow.name, transition }) : run(workflow.name, transition).catch(() => undefined)
                }
              >
                <span className="wf-item-icon" aria-hidden>
                  <Icon name="arrowRight" size={14} />
                </span>
                <span className="wf-item-text">
                  <span className="wf-item-label">{transition.label}</span>
                  <span className="wf-item-to">
                    {transition.to.map((p) => {
                      const place = placeOf(workflow, p);
                      return <StatusBadge key={p} label={place?.label ?? p} color={place?.color} />;
                    })}
                  </span>
                </span>
              </Dropdown.Item>
            ))}
            {!transitions.length && <div className="menu-empty muted small">{t('workflow.noTransitions')}</div>}
            {onHistory && (
              <>
                <Dropdown.Separator className="menu-sep" />
                <Dropdown.Item className="menu-item" onSelect={onHistory}>
                  <Icon name="history" size={15} /> {t('workflow.viewHistory')}
                </Dropdown.Item>
              </>
            )}
          </Dropdown.Content>
        </Dropdown.Portal>
      </Dropdown.Root>
      {apply.isError && !pending && (
        <span className="field-error" role="alert">
          {apply.error.message}
        </span>
      )}
      <Dialog.Root open={!!pending} onOpenChange={(o) => !o && setPending(null)}>
        <Dialog.Portal>
          <Dialog.Overlay className="overlay" />
          <Dialog.Content className="dialog" aria-describedby={undefined}>
            <Dialog.Title className="dialog-title">{pending?.transition.label}</Dialog.Title>
            <label className="field">
              <span>
                {t('workflow.comment')}
                {pending?.transition.commentRequired ? ' *' : ''}
              </span>
              <textarea className="input textarea" rows={4} autoFocus value={note} onChange={(e) => setNote(e.target.value)} />
            </label>
            {apply.isError && <div className="form-error">{apply.error.message}</div>}
            <div className="dialog-actions">
              <button type="button" className="btn" onClick={() => setPending(null)}>
                {t('common.cancel')}
              </button>
              <button
                type="button"
                className="btn btn-primary"
                disabled={apply.isPending || (!!pending?.transition.commentRequired && !note.trim())}
                onClick={() => pending && run(pending.workflow, pending.transition, note).catch(() => undefined)}
              >
                {pending?.transition.label}
              </button>
            </div>
          </Dialog.Content>
        </Dialog.Portal>
      </Dialog.Root>
    </>
  );
}
