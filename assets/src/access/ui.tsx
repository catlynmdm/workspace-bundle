import { bootstrap } from '../bootstrap';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { useAccessText } from './text';

// Line icons only these screens use, in the same style as layout/icons.
const glyphs: Record<string, string> = {
  plus: 'M12 5v14M5 12h14',
  pencil: 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
  bin: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
  copy: 'M9 9h11v11H9zM5 15H4V4h11v1',
  history: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 3',
};

export function Glyph({ name, size = 16 }: { name: keyof typeof glyphs; size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8}
      strokeLinecap="round" strokeLinejoin="round" aria-hidden focusable="false">
      <path d={glyphs[name]} />
    </svg>
  );
}

export function initials(name: string): string {
  const parts = name.trim().split(/[\s._@-]+/).filter(Boolean);
  return ((parts[0]?.[0] ?? '?') + (parts.length > 1 ? parts[parts.length - 1][0] : parts[0]?.[1] ?? '')).toUpperCase();
}

export function avatarUrl(id: number, stamp?: string | number): string {
  return `${bootstrap.apiBase}/access/users/${id}/avatar${stamp ? `?v=${encodeURIComponent(String(stamp))}` : ''}`;
}

/** The uploaded picture when there is one, the initials otherwise. */
export function Avatar({ name, muted, src, size }: { name: string; muted?: boolean; src?: string | null; size?: number }) {
  const style = size ? { width: size, height: size, fontSize: Math.round(size / 2.6) } : undefined;
  if (src) return <img className={`acc-avatar${muted ? ' is-muted' : ''}`} src={src} alt="" style={style} />;
  return <span className={`acc-avatar${muted ? ' is-muted' : ''}`} style={style} aria-hidden>{initials(name)}</span>;
}

/** A checkbox that can also show "some of it": for matrix cells and column toggles. */
export function TriCheck({ checked, partial, disabled, label, onChange }: {
  checked: boolean;
  partial?: boolean;
  disabled?: boolean;
  label: string;
  onChange: (on: boolean) => void;
}) {
  const ref = useRef<HTMLInputElement>(null);
  useEffect(() => {
    if (ref.current) ref.current.indeterminate = !!partial && !checked;
  }, [partial, checked]);
  return (
    <input ref={ref} type="checkbox" className="acc-check" checked={checked} disabled={disabled}
      aria-label={label} onChange={(e) => onChange(e.target.checked)} />
  );
}

export function Switch({ on, label, disabled, onChange }: { on: boolean; label: string; disabled?: boolean; onChange: (on: boolean) => void }) {
  return (
    <button type="button" role="switch" aria-checked={on} aria-label={label} disabled={disabled}
      className={`acc-switch${on ? ' is-on' : ''}`} onClick={() => onChange(!on)}>
      <span />
    </button>
  );
}

export function Tabs<T extends string>({ tabs, value, onChange, label }: {
  tabs: { id: T; label: string; count?: number }[];
  value: T;
  onChange: (id: T) => void;
  label: string;
}) {
  return (
    <div className="tabs" role="tablist" aria-label={label}>
      {tabs.map((tab) => (
        <button key={tab.id} type="button" role="tab" aria-selected={value === tab.id}
          className={value === tab.id ? 'is-on' : undefined} onClick={() => onChange(tab.id)}>
          {tab.label}
          {tab.count !== undefined && <span className="acc-tab-count">{tab.count}</span>}
        </button>
      ))}
    </div>
  );
}

export function Confirm({ open, title, body, action, danger, busy, onConfirm, onClose }: {
  open: boolean;
  title: string;
  body: ReactNode;
  action: string;
  danger?: boolean;
  busy?: boolean;
  onConfirm: () => void;
  onClose: () => void;
}) {
  const { a } = useAccessText();
  return (
    <Dialog.Root open={open} onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{title}</Dialog.Title>
          <p>{body}</p>
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{a('common.cancel')}</button>
            <button type="button" className={`btn ${danger ? 'btn-danger' : 'btn-primary'}`} disabled={busy} onClick={onConfirm}>
              {action}
            </button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

/** Short-lived confirmation in the corner, like the jobs menu's. */
export function useToast() {
  const [message, setMessage] = useState<{ text: string; warn?: boolean } | null>(null);
  useEffect(() => {
    if (!message) return;
    const timer = window.setTimeout(() => setMessage(null), 4000);
    return () => window.clearTimeout(timer);
  }, [message]);
  const node = message ? (
    <div className="toast-stack" role="status" aria-live="polite">
      <div className={`toast${message.warn ? ' toast-warn' : ''}`}><div>{message.text}</div></div>
    </div>
  ) : null;
  return { show: (text: string, warn?: boolean) => setMessage({ text, warn }), node };
}

/** Field errors from a 422, keyed like the API's (`email`, `workspaces.object.0`, `_`). */
export function fieldErrors(error: unknown): Record<string, string> {
  const body = (error as { body?: { errors?: Record<string, string> } } | null)?.body;
  return body?.errors ?? {};
}
