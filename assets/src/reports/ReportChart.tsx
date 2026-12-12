import { useEffect, useMemo, useRef, useState } from 'react';
import type { GroupedRow } from './api';

/**
 * Charts for one series: ranked bars, or a line over time. One colour (the brand blue,
 * checked for contrast on white); the title names the series, so there is no legend.
 */

interface Props {
  rows: GroupedRow[];
  label: (row: GroupedRow) => string;
  format: (value: number) => string;
  /** for "x % of all" in the tooltip; only when the values are counts */
  total?: number;
}

export function BarChart({ rows, label, format, total }: Props) {
  const max = Math.max(0, ...rows.map((r) => r.value ?? 0));
  const [hover, setHover] = useState<number | null>(null);
  return (
    <div className="rbar" role="img" aria-label={rows.map((r) => `${label(r)}: ${r.value === null ? '–' : format(r.value)}`).join(', ')}>
      {rows.map((r, i) => {
        const pct = max > 0 && r.value ? Math.max(0.6, (r.value / max) * 100) : 0;
        return (
          <div key={`${r.key}-${i}`} className={`rbar-row${hover === i ? ' is-hover' : ''}${i === 0 && r.key !== null ? ' is-top' : ''}`} onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
            <span className="rbar-rank" aria-hidden>{r.key === null ? '' : i + 1}</span>
            <span className={`rbar-label${r.key === null ? ' muted' : ''}`} title={label(r)}>
              {label(r)}
            </span>
            <span className="rbar-track">
              <span className="rbar-fill" style={{ width: `${pct}%` }} />
              <span className="rbar-value">
                {r.value === null ? '–' : format(r.value)}
                {total && r.value ? <small>{Math.round((r.value / total) * 1000) / 10} %</small> : null}
              </span>
              {hover === i && (
                <span className="chart-tip" style={{ left: `min(${pct}%, calc(100% - 160px))` }}>
                  <strong>{label(r)}</strong>
                  <span>
                    {r.value === null ? '–' : format(r.value)}
                    {total && r.value ? ` · ${Math.round((r.value / total) * 1000) / 10} %` : ''}
                  </span>
                </span>
              )}
            </span>
          </div>
        );
      })}
    </div>
  );
}

/** Clean axis ticks: 0, 1, 2, 5 × 10ⁿ steps */
function ticks(max: number, count = 4): number[] {
  if (max <= 0) return [0, 1];
  const raw = max / count;
  const mag = 10 ** Math.floor(Math.log10(raw));
  const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw) ?? raw;
  const out = [];
  for (let v = 0; v <= max + step * 0.001; v += step) out.push(Math.round(v * 1e6) / 1e6);
  if (out[out.length - 1] < max) out.push(out[out.length - 1] + step);
  return out;
}

export function LineChart({ rows, label, format }: Props) {
  const box = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(720);
  const [hover, setHover] = useState<number | null>(null);
  useEffect(() => {
    const el = box.current;
    if (!el) return;
    const ro = new ResizeObserver(([e]) => setWidth(Math.max(320, e.contentRect.width)));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const points = rows.filter((r) => r.key !== null);
  const height = 260;
  const pad = { top: 16, right: 20, bottom: 28, left: 48 };
  const w = width - pad.left - pad.right;
  const h = height - pad.top - pad.bottom;
  const yTicks = useMemo(() => ticks(Math.max(0, ...points.map((p) => p.value ?? 0))), [points]);
  const yMax = yTicks[yTicks.length - 1] || 1;
  const x = (i: number) => pad.left + (points.length < 2 ? w / 2 : (i / (points.length - 1)) * w);
  const y = (v: number) => pad.top + h - (v / yMax) * h;
  const path = points.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.value ?? 0).toFixed(1)}`).join(' ');
  const area = points.length > 1 ? `${path} L${x(points.length - 1)},${pad.top + h} L${x(0)},${pad.top + h} Z` : '';
  const every = Math.max(1, Math.ceil(points.length / Math.floor(w / 70)));

  const onMove = (e: React.MouseEvent<SVGRectElement>) => {
    const rect = e.currentTarget.getBoundingClientRect();
    const rel = (e.clientX - rect.left) / rect.width;
    setHover(Math.max(0, Math.min(points.length - 1, Math.round(rel * (points.length - 1)))));
  };

  const last = points.length - 1;
  return (
    <div className="rline" ref={box}>
      <svg width={width} height={height} role="img" aria-label={points.map((p) => `${label(p)}: ${format(p.value ?? 0)}`).join(', ')}>
        {yTicks.map((t) => (
          <g key={t}>
            <line className="chart-grid" x1={pad.left} x2={pad.left + w} y1={y(t)} y2={y(t)} />
            <text className="chart-axis" x={pad.left - 8} y={y(t)} dy="0.32em" textAnchor="end">
              {format(t)}
            </text>
          </g>
        ))}
        {points.map((p, i) =>
          i % every === 0 || i === last ? (
            <text key={i} className="chart-axis" x={x(i)} y={height - 8} textAnchor={i === 0 && points.length > 1 ? 'start' : i === last && points.length > 1 ? 'end' : 'middle'}>
              {label(p)}
            </text>
          ) : null,
        )}
        {area && <path className="chart-area" d={area} />}
        <path className="chart-line" d={path} />
        {last >= 0 && <circle className="chart-dot" cx={x(last)} cy={y(points[last].value ?? 0)} r={4} />}
        {hover !== null && points[hover] && (
          <g>
            <line className="chart-cross" x1={x(hover)} x2={x(hover)} y1={pad.top} y2={pad.top + h} />
            <circle className="chart-dot" cx={x(hover)} cy={y(points[hover].value ?? 0)} r={5} />
          </g>
        )}
        <rect x={pad.left} y={pad.top} width={w} height={h} fill="transparent" onMouseMove={onMove} onMouseLeave={() => setHover(null)} />
      </svg>
      {hover !== null && points[hover] && (
        <div className="chart-tip" style={{ left: Math.min(x(hover) + 12, width - 170), top: y(points[hover].value ?? 0) - 10 }}>
          <strong>{label(points[hover])}</strong>
          <span>{format(points[hover].value ?? 0)}</span>
        </div>
      )}
    </div>
  );
}
