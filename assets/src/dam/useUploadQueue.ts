import { useCallback, useEffect, useRef, useState } from 'react';
import { cancelUpload, chunkedUpload, followJob, isAbort, keepDuplicate, type Duplicate, type UploadResult } from './upload';

export type UploadStatus = 'queued' | 'uploading' | 'processing' | 'duplicate' | 'done' | 'error' | 'cancelled' | 'skipped';

export interface UploadItem {
  key: number;
  name: string;
  size: number;
  share: number;
  status: UploadStatus;
  error?: string;
  duplicates?: Duplicate[];
  uploadId?: string;
  /** Sub folder below the target, from a folder upload. */
  path?: string;
  /** The new asset, once stored. */
  assetId?: number;
  assetType?: string;
}

type Job = { item: UploadItem; file: File; folder: number; path?: string; ctrl: AbortController };
/** A file to upload, with the sub folder it came from in a folder upload. */
export type QueuedFile = File | { file: File; path?: string };

const FINAL: UploadStatus[] = ['done', 'error', 'cancelled', 'skipped'];
let nextKey = 1;

/**
 * Files upload one after another in parts. A file already in the library waits for a
 * decision (upload anyway or skip) while the others go on; "for all" answers the rest
 * of the batch the same way. A large file is stored by a server job ("processing") while
 * the next file goes up. onSettled runs when nothing is left to do.
 */
export function useUploadQueue(opts: { maxMb: number; tooLarge: (mb: number) => string; onSettled: (done: number, total: number, items: UploadItem[]) => void }) {
  const [items, setItems] = useState<UploadItem[]>([]);
  const jobs = useRef<Job[]>([]);
  const running = useRef(false);
  const policy = useRef<'keep' | 'skip' | null>(null);
  const optsRef = useRef(opts);
  optsRef.current = opts;

  const patch = useCallback((key: number, p: Partial<UploadItem>) => {
    const job = jobs.current.find((j) => j.item.key === key);
    if (job) job.item = { ...job.item, ...p };
    setItems(jobs.current.map((j) => j.item));
  }, []);

  const settleIfIdle = useCallback(() => {
    const all = jobs.current.map((j) => j.item);
    if (running.current || all.some((i) => !FINAL.includes(i.status))) return;
    if (all.length) optsRef.current.onSettled(all.filter((i) => i.status === 'done').length, all.length, all);
    policy.current = null;
  }, []);

  /** A finished upload, or the job that stores it; the queue does not wait for the job. */
  const finished = useCallback((key: number, r: Exclude<UploadResult, { kind: 'duplicate' }>) => {
    if (r.kind === 'done') return patch(key, { status: 'done', share: 1, assetId: r.asset.id, assetType: r.asset.type });
    patch(key, { status: 'processing', share: 1 });
    const signal = jobs.current.find((j) => j.item.key === key)?.ctrl.signal;
    void followJob(r.jobId, { signal })
      .then((asset) => patch(key, { status: 'done', assetId: asset.id, assetType: asset.type }), (e) => patch(key, isAbort(e) ? { status: 'cancelled' } : { status: 'error', error: (e as Error).message }))
      .finally(settleIfIdle);
  }, [patch, settleIfIdle]);

  const decide = useCallback(async (key: number, choice: 'keep' | 'skip') => {
    const job = jobs.current.find((j) => j.item.key === key);
    if (!job?.item.uploadId || job.item.status !== 'duplicate') return;
    const id = job.item.uploadId;
    patch(key, { status: 'uploading' });
    try {
      if (choice === 'keep') {
        const r = await keepDuplicate(id);
        if (r.kind !== 'duplicate') finished(key, r);
      } else {
        await cancelUpload(id);
        patch(key, { status: 'skipped' });
      }
    } catch (e) {
      patch(key, { status: 'error', error: (e as Error).message });
    }
    settleIfIdle();
  }, [finished, patch, settleIfIdle]);

  const run = useCallback(async () => {
    if (running.current) return;
    running.current = true;
    for (let job = jobs.current.find((j) => j.item.status === 'queued'); job; job = jobs.current.find((j) => j.item.status === 'queued')) {
      const key = job.item.key;
      patch(key, { status: 'uploading' });
      try {
        const r = await chunkedUpload(job.file, job.folder, { signal: job.ctrl.signal, path: job.path, onProgress: (share) => patch(key, { share }) });
        if (r.kind !== 'duplicate') {
          finished(key, r);
        } else {
          patch(key, { status: 'duplicate', duplicates: r.duplicates, uploadId: r.uploadId });
          if (policy.current) void decide(key, policy.current);
        }
      } catch (e) {
        patch(key, isAbort(e) ? { status: 'cancelled' } : { status: 'error', error: (e as Error).message });
      }
    }
    running.current = false;
    settleIfIdle();
  }, [decide, finished, patch, settleIfIdle]);

  const add = useCallback((files: QueuedFile[], folder: number) => {
    // a new batch starts clean: finished rows go
    if (!running.current && jobs.current.every((j) => FINAL.includes(j.item.status))) jobs.current = [];
    const max = optsRef.current.maxMb * 1024 * 1024;
    for (const entry of files) {
      const { file, path } = entry instanceof File ? { file: entry, path: undefined } : entry;
      const big = optsRef.current.maxMb > 0 && file.size > max;
      jobs.current.push({
        item: { key: nextKey++, name: file.name, path, size: file.size, share: 0, status: big ? 'error' : 'queued', error: big ? optsRef.current.tooLarge(optsRef.current.maxMb) : undefined },
        file,
        folder,
        path,
        ctrl: new AbortController(),
      });
    }
    setItems(jobs.current.map((j) => j.item));
    void run();
  }, [run]);

  const cancel = useCallback((key: number) => {
    const job = jobs.current.find((j) => j.item.key === key);
    // a file being stored by the server cannot be called back
    if (!job || job.item.status === 'processing') return;
    if (job.item.status === 'duplicate') return void decide(key, 'skip');
    if (job.item.status === 'queued') patch(key, { status: 'cancelled' });
    job.ctrl.abort();
    settleIfIdle();
  }, [decide, patch, settleIfIdle]);

  const cancelAll = useCallback(() => {
    jobs.current.filter((j) => !FINAL.includes(j.item.status)).forEach((j) => cancel(j.item.key));
  }, [cancel]);

  const answer = useCallback((key: number, choice: 'keep' | 'skip', forAll: boolean) => {
    if (forAll) {
      policy.current = choice;
      jobs.current.filter((j) => j.item.status === 'duplicate').forEach((j) => void decide(j.item.key, choice));
    } else {
      void decide(key, choice);
    }
  }, [decide]);

  const clear = useCallback(() => {
    jobs.current = jobs.current.filter((j) => !FINAL.includes(j.item.status));
    setItems(jobs.current.map((j) => j.item));
  }, []);

  // leaving the page stops what is still sending
  useEffect(() => () => jobs.current.forEach((j) => j.ctrl.abort()), []);

  return { items, add, cancel, cancelAll, answer, clear, busy: items.some((i) => !FINAL.includes(i.status)) };
}
