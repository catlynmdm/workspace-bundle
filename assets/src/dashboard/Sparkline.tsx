/** A small trend line without axes; the figure beside it carries the value. */
export function Sparkline({ values, label, width = 96, height = 32 }: { values: number[]; label: string; width?: number; height?: number }) {
  if (values.length < 2) return null;
  const min = Math.min(...values);
  const span = Math.max(...values) - min || 1;
  const step = (width - 4) / (values.length - 1);
  const points = values.map((v, i) => [2 + i * step, height - 3 - ((v - min) / span) * (height - 6)] as const);
  const line = points.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`).join('');
  const [lastX, lastY] = points[points.length - 1];
  return (
    <svg className="spark" width={width} height={height} viewBox={`0 0 ${width} ${height}`} role="img" aria-label={label}>
      <path className="spark-area" d={`${line}L${lastX.toFixed(1)},${height}L2,${height}Z`} />
      <path className="spark-line" d={line} />
      <circle className="spark-dot" cx={lastX} cy={lastY} r={2.5} />
    </svg>
  );
}
