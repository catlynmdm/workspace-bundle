import { useLayoutEffect, useRef, useState } from 'react';
import { useI18n } from '../i18n';

export interface BarSeries {
  id: string;
  label: string;
  color: string;
}

export interface BarDatum {
  key: string;
  label: string;
  /** Longer label for the tooltip. */
  title: string;
  values: Record<string, number>;
}

const HEIGHT = 220;
const PAD = { top: 12, right: 8, bottom: 24, left: 36 };
const GAP = 2;
const RADIUS = 4;

/** Rect with rounded top corners only; the bottom stays flat on the baseline. */
function topRounded(x: number, y: number, w: number, h: number, r: number): string {
  const rr = Math.min(r, w / 2, h);
  return `M${x},${y + h}V${y + rr}Q${x},${y} ${x + rr},${y}H${x + w - rr}Q${x + w},${y} ${x + w},${y + rr}V${y + h}Z`;
}

function niceMax(value: number): number {
  if (value <= 4) return 4;
  const step = Math.pow(10, Math.floor(Math.log10(value)));
  for (const m of [1, 2, 2.5, 5, 10]) {
    if (m * step >= value) return m * step;
  }
  return 10 * step;
}

/** Stacked columns with a per-column hover tooltip. Series order is bottom to top. */
export function StackedBars({ data, series, ariaLabel }: { data: BarDatum[]; series: BarSeries[]; ariaLabel: string }) {
  const { number } = useI18n();
  const box = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(600);
  const [hover, setHover] = useState<number | null>(null);

  useLayoutEffect(() => {
    const el = box.current;
    if (!el) return;
    const ro = new ResizeObserver(([entry]) => setWidth(Math.max(200, entry.contentRect.width)));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const totals = data.map((d) => series.reduce((sum, s) => sum + (d.values[s.id] ?? 0), 0));
  const max = niceMax(Math.max(0, ...totals));
  const plotW = width - PAD.left - PAD.right;
  const plotH = HEIGHT - PAD.top - PAD.bottom;
  const band = plotW / Math.max(1, data.length);
  const barW = Math.max(2, Math.min(28, band * 0.7));
  const y = (v: number) => PAD.top + plotH - (v / max) * plotH;
  const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => Math.round(max * f));
  const labelEvery = Math.max(1, Math.ceil(data.length / Math.floor(plotW / 48)));

  const tip = hover !== null ? data[hover] : null;
  // beside the column, flipping to the left half-way across so it never covers the bar
  const flip = hover !== null && hover > data.length / 2;
  const tipX = hover !== null ? PAD.left + band * hover + (flip ? (band - barW) / 2 - 8 : (band + barW) / 2 + 8) : 0;

  return (
    <div className="viz">
      <ul className="viz-legend">
        {series.map((s) => (
          <li key={s.id}>
            <span className="viz-swatch" style={{ background: s.color }} />
            {s.label}
          </li>
        ))}
      </ul>
      <div className="viz-plot" ref={box} onMouseLeave={() => setHover(null)}>
        <svg width={width} height={HEIGHT} role="img" aria-label={ariaLabel}>
          {ticks.map((tk) => (
            <g key={tk}>
              <line x1={PAD.left} x2={width - PAD.right} y1={y(tk)} y2={y(tk)} className="viz-grid" />
              <text x={PAD.left - 6} y={y(tk)} dy="0.32em" textAnchor="end" className="viz-axis">
                {number(tk)}
              </text>
            </g>
          ))}
          {data.map((d, i) => {
            const x = PAD.left + band * i + (band - barW) / 2;
            let base = 0;
            const drawn = series.filter((s) => (d.values[s.id] ?? 0) > 0);
            return (
              <g key={d.key} opacity={hover === null || hover === i ? 1 : 0.45}>
                {drawn.map((s, j) => {
                  const v = d.values[s.id] ?? 0;
                  const top = y(base + v);
                  // the surface gap sits under every segment except the first
                  const h = Math.max(0, y(base) - top - (j > 0 ? GAP : 0));
                  base += v;
                  const isTop = j === drawn.length - 1;
                  return isTop ? (
                    <path key={s.id} d={topRounded(x, top, barW, h, RADIUS)} fill={s.color} />
                  ) : (
                    <rect key={s.id} x={x} y={top} width={barW} height={h} fill={s.color} />
                  );
                })}
                {i % labelEvery === 0 && (
                  <text x={x + barW / 2} y={HEIGHT - 6} textAnchor="middle" className="viz-axis">
                    {d.label}
                  </text>
                )}
              </g>
            );
          })}
          <line x1={PAD.left} x2={width - PAD.right} y1={y(0)} y2={y(0)} className="viz-baseline" />
          {/* hit targets span the full column, wider than the bar */}
          {data.map((d, i) => (
            <rect
              key={d.key}
              x={PAD.left + band * i}
              y={PAD.top}
              width={band}
              height={plotH}
              fill="transparent"
              onMouseEnter={() => setHover(i)}
            />
          ))}
        </svg>
        {tip && (
          <div className={`viz-tip${flip ? ' is-left' : ''}`} style={{ left: tipX }}>
            <div className="viz-tip-title">{tip.title}</div>
            {series
              .filter((s) => tip.values[s.id])
              .reverse()
              .map((s) => (
                <div key={s.id} className="viz-tip-row">
                  <span className="viz-swatch" style={{ background: s.color }} />
                  <span className="grow">{s.label}</span>
                  <b>{number(tip.values[s.id])}</b>
                </div>
              ))}
            <div className="viz-tip-row viz-tip-total">
              <span className="grow">Σ</span>
              <b>{number(totals[hover!])}</b>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
