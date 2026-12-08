/** 1.6 MB, 360.4 KB: the way the PoC labels files. */
export function fileSize(bytes: number): string {
  if (!bytes) return '0 KB';
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  if (bytes < 1024 * 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
  return `${(bytes / 1024 / 1024 / 1024).toFixed(2)} GB`;
}

/** The label under a tile: JPG · 1.6 MB. */
export function tileMeta(extension: string, size: number): string {
  return `${(extension || 'file').toUpperCase()} · ${fileSize(size)}`;
}

/** Unix seconds as ISO, for the shared date helpers. */
export const iso = (seconds: number) => new Date(seconds * 1000).toISOString();

/** Ranges of ids for shift-click selection in a list. */
export function rangeSelect(order: number[], selected: Set<number>, from: number | null, to: number): Set<number> {
  const next = new Set(selected);
  const a = from === null ? -1 : order.indexOf(from);
  const b = order.indexOf(to);
  if (a < 0 || b < 0) {
    if (next.has(to)) next.delete(to);
    else next.add(to);
    return next;
  }
  const [lo, hi] = a < b ? [a, b] : [b, a];
  for (let i = lo; i <= hi; i++) next.add(order[i]);
  return next;
}
