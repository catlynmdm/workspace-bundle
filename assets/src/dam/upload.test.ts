import { describe, expect, it, vi } from 'vitest';
import { ApiError } from '../api/client';
import { chunkedUpload, isAbort, type Transport } from './upload';

function fake(over: Partial<Transport> = {}) {
  const parts: [number, number][] = [];
  const t: Transport = {
    start: vi.fn(async () => ({ id: 'u1', chunkSize: 4 })),
    part: vi.fn(async (_id, index, data, onProgress) => {
      parts.push([index, data.size]);
      onProgress(data.size);
    }),
    complete: vi.fn(async () => ({ kind: 'done' as const, asset: { id: 7 } as never })),
    cancel: vi.fn(async () => undefined),
    ...over,
  };
  return { t, parts };
}

const file = (n: number) => Object.assign(new Blob(['x'.repeat(n)]), { name: 'a.bin' });

describe('chunkedUpload', () => {
  it('sends the file in parts and reports progress', async () => {
    const { t, parts } = fake();
    const seen: number[] = [];
    const r = await chunkedUpload(file(10), 3, { signal: new AbortController().signal, onProgress: (s) => seen.push(s), transport: t });
    expect(parts).toEqual([[0, 4], [1, 4], [2, 2]]);
    expect(t.start).toHaveBeenCalledWith('a.bin', 10, 3);
    expect(t.complete).toHaveBeenCalledWith('u1', 'ask');
    expect(seen[seen.length - 1]).toBe(1);
    expect(r.kind).toBe('done');
  });

  it('sends no parts for an empty file', async () => {
    const { t, parts } = fake();
    await chunkedUpload(file(0), 1, { signal: new AbortController().signal, onProgress: () => undefined, transport: t });
    expect(parts).toEqual([]);
    expect(t.complete).toHaveBeenCalled();
  });

  it('retries a part after a network error but not after a refusal', async () => {
    let calls = 0;
    const { t } = fake({ part: vi.fn(async () => { if (++calls === 1) throw new Error('Network error'); }) });
    await chunkedUpload(file(3), 1, { signal: new AbortController().signal, onProgress: () => undefined, transport: t });
    expect(calls).toBe(2);

    const refused = fake({ part: vi.fn(async () => { throw new ApiError(422, 'too big'); }) });
    await expect(chunkedUpload(file(3), 1, { signal: new AbortController().signal, onProgress: () => undefined, transport: refused.t })).rejects.toThrow('too big');
    expect(refused.t.part).toHaveBeenCalledTimes(1);
  });

  it('cancels on the server when aborted', async () => {
    const ctrl = new AbortController();
    const { t } = fake({ part: vi.fn(async () => ctrl.abort()) });
    const err = await chunkedUpload(file(10), 1, { signal: ctrl.signal, onProgress: () => undefined, transport: t }).catch((e) => e);
    expect(isAbort(err)).toBe(true);
    expect(t.cancel).toHaveBeenCalledWith('u1');
    expect(t.complete).not.toHaveBeenCalled();
  });
});
