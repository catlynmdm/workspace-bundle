/** Score ring; red below 50, amber below 80, green from 80. */
export function scoreTone(score: number): 'low' | 'mid' | 'high' {
  return score < 50 ? 'low' : score < 80 ? 'mid' : 'high';
}

export function CompletenessRing({ score, size = 28, label }: { score: number | null | undefined; size?: number; label?: string }) {
  if (score === null || score === undefined) return <span className="ring ring-none" style={{ width: size, height: size }} aria-label={label} />;
  const stroke = size > 40 ? 5 : 3;
  const r = (size - stroke) / 2;
  const c = 2 * Math.PI * r;
  return (
    <span className={`ring ring-${scoreTone(score)}`} style={{ width: size, height: size }} role="img" aria-label={`${label ? `${label}: ` : ''}${score}%`}>
      <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden>
        <circle cx={size / 2} cy={size / 2} r={r} strokeWidth={stroke} className="ring-track" fill="none" />
        <circle
          cx={size / 2}
          cy={size / 2}
          r={r}
          strokeWidth={stroke}
          className="ring-value"
          fill="none"
          strokeDasharray={`${(c * score) / 100} ${c}`}
          transform={`rotate(-90 ${size / 2} ${size / 2})`}
          strokeLinecap="round"
        />
      </svg>
      <span className="ring-text" style={{ fontSize: Math.max(9, size * 0.28) }}>
        {score}
      </span>
    </span>
  );
}
