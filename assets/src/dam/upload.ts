import { api, ApiError } from '../api/client';
import { bootstrap } from '../bootstrap';
import type { AssetTile } from './types';

export type Duplicate = AssetTile & { path: string };

export type UploadResult =
  | { kind: 'done'; asset: AssetTile }
  | { kind: 'duplicate'; uploadId: string; duplicates: Duplicate[] }
  // a large file: the server stores it in a background job, see followJob()
  | { kind: 'job'; jobId: number };

export interface UploadJob {
  status: 'queued' | 'running' | 'done' | 'failed' | 'cancelled';
  asset?: AssetTile | null;
  errors: { message: string }[];
  message: string | null;
}

/** How the parts travel; swapped out in tests. */
export interface Transport {
  start(name: string, size: number, folderId: number, path?: string): Promise<{ id: string; chunkSize: number }>;
  part(id: string, index: number, data: Blob, onProgress: (loaded: number) => void, signal: AbortSignal): Promise<void>;
  complete(id: string, duplicates: 'ask' | 'keep'): Promise<UploadResult>;
  cancel(id: string): Promise<void>;
  job(id: number): Promise<UploadJob>;
}

const RETRIES = 3;

/**
 * Sends a file in parts so large videos and archives get through proxies and time limits.
 * Each part is retried a few times; aborting cancels the upload on the server too.
 * A file that is already in the library comes back as "duplicate" with the upload still
 * open: finish it with keepDuplicate() or drop it with cancelUpload().
 */
export async function chunkedUpload(
  file: Blob & { name: string },
  folderId: number,
  opts: { signal: AbortSignal; onProgress: (share: number) => void; transport?: Transport; path?: string },
): Promise<UploadResult> {
  const t = opts.transport ?? http;
  const { id, chunkSize } = await t.start(file.name, file.size, folderId, opts.path);
  const parts = Math.ceil(file.size / chunkSize);
  const abort = () => void t.cancel(id).catch(() => undefined);
  opts.signal.addEventListener('abort', abort, { once: true });
  try {
    for (let i = 0; i < parts; i++) {
      const data = file.slice(i * chunkSize, Math.min(file.size, (i + 1) * chunkSize));
      for (let attempt = 1; ; attempt++) {
        if (opts.signal.aborted) throw abortError();
        try {
          await t.part(id, i, data, (loaded) => opts.onProgress(file.size ? (i * chunkSize + loaded) / file.size : 1), opts.signal);
          break;
        } catch (e) {
          // a refused part or a cancel will not get better by sending it again
          if (opts.signal.aborted || e instanceof ApiError || attempt >= RETRIES) throw e;
        }
      }
    }
    opts.onProgress(1);
    if (opts.signal.aborted) throw abortError();
    return await t.complete(id, 'ask');
  } finally {
    opts.signal.removeEventListener('abort', abort);
  }
}

export const keepDuplicate = (uploadId: string, transport: Transport = http) => transport.complete(uploadId, 'keep');

/** Waits for the job that stores a large upload; resolves with the new asset. */
export async function followJob(jobId: number, opts: { signal?: AbortSignal; pollMs?: number; transport?: Transport } = {}): Promise<AssetTile> {
  const t = opts.transport ?? http;
  for (;;) {
    if (opts.signal?.aborted) throw abortError();
    const job = await t.job(jobId);
    if (job.status === 'done' && job.asset) return job.asset;
    if (job.status === 'done' || job.status === 'failed' || job.status === 'cancelled') {
      throw new Error(job.errors[0]?.message ?? job.message ?? 'The file could not be stored.');
    }
    await new Promise((resolve) => setTimeout(resolve, opts.pollMs ?? 1500));
  }
}
export const cancelUpload = (uploadId: string, transport: Transport = http) => transport.cancel(uploadId);

const abortError = () => new DOMException('Upload cancelled', 'AbortError');
export const isAbort = (e: unknown) => e instanceof DOMException && e.name === 'AbortError';

const json = (body: unknown) => JSON.stringify(body);

export const http: Transport = {
  start: (name, size, folderId, path) => api('/asset-library/uploads', { method: 'POST', body: json({ name, size, folderId, path }) }),
  part: (id, index, data, onProgress, signal) =>
    new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('PUT', `${bootstrap.apiBase}/asset-library/uploads/${id}/${index}`);
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('Content-Type', 'application/octet-stream');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('x-catlyn-csrf-token', bootstrap.csrfToken);
      xhr.upload.onprogress = (e) => e.lengthComputable && onProgress(e.loaded);
      const stop = () => xhr.abort();
      signal.addEventListener('abort', stop, { once: true });
      xhr.onloadend = () => signal.removeEventListener('abort', stop);
      xhr.onabort = () => reject(abortError());
      xhr.onerror = () => reject(new Error('Network error'));
      xhr.onload = () => {
        if (xhr.status >= 200 && xhr.status < 300) return resolve();
        let body: { message?: string; errors?: Record<string, string> } | undefined;
        try {
          body = JSON.parse(xhr.responseText);
        } catch {
          /* not json */
        }
        reject(new ApiError(xhr.status, body?.errors?.part ?? body?.message ?? xhr.statusText, body));
      };
      xhr.send(data);
    }),
  complete: async (id, duplicates) => {
    try {
      const r = await api<{ asset?: AssetTile; job?: { id: number } }>(`/asset-library/uploads/${id}/complete`, { method: 'POST', body: json({ duplicates }) });
      return r.job ? { kind: 'job', jobId: r.job.id } : { kind: 'done', asset: r.asset! };
    } catch (e) {
      const body = e instanceof ApiError ? (e.body as { error?: string; duplicates?: Duplicate[] } | undefined) : undefined;
      if (e instanceof ApiError && e.status === 409 && body?.error === 'duplicate') {
        return { kind: 'duplicate', uploadId: id, duplicates: body.duplicates ?? [] };
      }
      throw e;
    }
  },
  cancel: (id) => api(`/asset-library/uploads/${id}`, { method: 'DELETE' }).then(() => undefined),
  job: (id) => api<{ job: UploadJob }>(`/jobs/${id}`).then((r) => r.job),
};
