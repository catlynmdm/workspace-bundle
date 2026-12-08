import type { ReactNode } from 'react';
import { Icon } from '../layout/icons';

/** Card header: icon, title with an optional count, a line under it and actions on the right. */
export function SectionHead({ id, icon, title, count, sub, children }: { id: string; icon: string; title: ReactNode; count?: string; sub?: ReactNode; children?: ReactNode }) {
  return (
    <header className="section-head">
      <span className="section-icon" aria-hidden>
        {icon.startsWith('/') || icon.startsWith('http') ? <img src={icon} alt="" width={16} height={16} /> : <Icon name={icon} size={16} />}
      </span>
      <div className="section-titles">
        <h2 id={`h-${id}`}>
          {title}
          {count && <span className="section-count"> · {count}</span>}
        </h2>
        {sub && <div className="section-sub">{sub}</div>}
      </div>
      {children && <div className="section-actions">{children}</div>}
    </header>
  );
}
