import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useClassText } from './text';
import type { ClassDiff } from './types';

const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

/** What a save changes; fields that lose their values must each be ticked. */
export function DiffDialog({ name, diff, busy, onClose, onSave }: { name: string; diff: ClassDiff; busy: boolean; onClose: () => void; onSave: (confirm: string[]) => void }) {
  const { c, typeName, setting } = useClassText();
  const [ticked, setTicked] = useState<string[]>([]);
  const ready = diff.dataLoss.every((f) => ticked.includes(f));

  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog ce-diff" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{c('diff.title', { name })}</Dialog.Title>
          <div className="ce-diff-body stack">
            {diff.settings.length > 0 && (
              <section>
                <h3 className="ce-h3">{c('diff.settings')}</h3>
                <ul className="ce-difflist">
                  {diff.settings.map((s) => <li key={s.key}><strong>{setting(s.key)}</strong> <span className="muted">{show(s.from)} → {show(s.to)}</span></li>)}
                </ul>
              </section>
            )}
            {diff.added.length > 0 && (
              <section>
                <h3 className="ce-h3 ce-add">{c('diff.added')}</h3>
                <ul className="ce-difflist">{diff.added.map((f) => <li key={f.name}><code>{f.name}</code> <span className="muted">{typeName(f.type)}</span></li>)}</ul>
              </section>
            )}
            {diff.renamed.length > 0 && (
              <section>
                <h3 className="ce-h3 ce-del">{c('diff.renamed')}</h3>
                <ul className="ce-difflist">{diff.renamed.map((f) => <li key={f.to}><code>{f.from}</code> → <code>{f.to}</code></li>)}</ul>
              </section>
            )}
            {diff.removed.length > 0 && (
              <section>
                <h3 className="ce-h3 ce-del">{c('diff.removed')}</h3>
                <ul className="ce-difflist">{diff.removed.map((f) => <li key={f.name}><code>{f.name}</code> <span className="muted">{typeName(f.type)}</span></li>)}</ul>
              </section>
            )}
            {diff.changed.length > 0 && (
              <section>
                <h3 className="ce-h3">{c('diff.changed')}</h3>
                <ul className="ce-difflist">
                  {diff.changed.map((f) => (
                    <li key={f.name}>
                      <code>{f.name}</code>{' '}
                      <span className="muted">{f.from ? c('diff.retyped', { from: typeName(f.from), to: typeName(f.to ?? '') }) : f.keys.map(setting).join(', ')}</span>
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {diff.moved.length > 0 && (
              <section>
                <h3 className="ce-h3">{c('diff.moved')}</h3>
                <ul className="ce-difflist">{diff.moved.map((f) => <li key={f.name}><code>{f.name}</code> <span className="muted">{f.from} → {f.to}</span></li>)}</ul>
              </section>
            )}
            {diff.layoutChanged && <p className="muted">{c('diff.layout')}</p>}
            {diff.dataLoss.length > 0 && (
              <fieldset className="ce-loss">
                <legend>{c('diff.loss')}</legend>
                {diff.dataLoss.map((f) => (
                  <label key={f} className="check">
                    <input type="checkbox" checked={ticked.includes(f)} onChange={(e) => setTicked(e.target.checked ? [...ticked, f] : ticked.filter((x) => x !== f))} />
                    {c('diff.lossItem', { name: f })}
                  </label>
                ))}
              </fieldset>
            )}
          </div>
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
            <button type="button" className={`btn ${diff.dataLoss.length ? 'btn-danger' : 'btn-primary'}`} disabled={!ready || busy} onClick={() => onSave(diff.dataLoss)}>
              {busy ? c('editor.saving') : c('diff.save')}
            </button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
