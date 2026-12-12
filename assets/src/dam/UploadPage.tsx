import { useMemo, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { useToast } from '../access/ui';
import { bootstrap } from '../bootstrap';
import { useAssetPages, useBulk, useMetadataFields, useUploadsDone } from './api';
import { MetaInput, metaLabel, TagEditor } from './controls';
import { FolderTree } from './FolderTree';
import { fileSize } from './format';
import { DamIcon } from './icons';
import { useDamText } from './text';
import { UploadList } from './UploadList';
import { useUploadQueue, type UploadItem } from './useUploadQueue';
import type { MetaField, MetaFieldDef, MetadataInput, MetaValue, Tag } from './types';
import './dam.css';

/** A chosen file and the sub folder it sits in ('' for none). */
type Staged = { key: string; file: File; path: string };

const SHOWN = 200;

/**
 * The upload page: pick files, a folder (its sub folders are recreated) or drop either;
 * fill metadata and tags once for the whole batch; upload in parts with duplicate checks.
 */
export function UploadPage() {
  const d = useDamText();
  const toast = useToast();
  const [params, setParams] = useSearchParams();
  const folder = Number(params.get('folder') ?? 1) || 1;
  const target = useAssetPages({ folder, q: '', type: '', sort: 'name', desc: false });
  const head = target.data?.pages[0];
  const fieldDefs = useMetadataFields();
  const bulk = useBulk();
  const uploadsDone = useUploadsDone();

  const [staged, setStaged] = useState<Staged[]>([]);
  const [keepStructure, setKeepStructure] = useState(true);
  const [values, setValues] = useState<Record<string, MetaValue>>({});
  const [lang, setLang] = useState('');
  const [tags, setTags] = useState<Tag[]>([]);
  const [phase, setPhase] = useState<'pick' | 'upload' | 'apply' | 'done'>('pick');
  const [applied, setApplied] = useState<number | null>(null);
  const [over, setOver] = useState(false);
  const [picking, setPicking] = useState(false);
  const filesInput = useRef<HTMLInputElement>(null);
  const folderInput = useRef<HTMLInputElement>(null);

  const fields: MetaField[] = useMemo(() => (fieldDefs.data?.fields ?? []).map(asField), [fieldDefs.data]);
  const defs = useMemo(() => new Map((fieldDefs.data?.fields ?? []).map((f) => [f.name, f])), [fieldDefs.data]);

  const finish = async (items: UploadItem[]) => {
    uploadsDone();
    const done = items.filter((i) => i.status === 'done' && i.assetId);
    const filled = Object.entries(values).filter(([, v]) => v !== '' && v !== null && v !== false);
    if (!done.length || (!filled.length && !tags.length)) return setPhase('done');
    setPhase('apply');
    let count = 0;
    try {
      if (tags.length) await bulk.mutateAsync({ action: 'tag', ids: done.map((i) => i.assetId!), tagIds: tags.map((t) => t.id) });
      // a field meant for one kind of asset is only written to that kind
      const byType = new Map<string, number[]>();
      done.forEach((i) => byType.set(i.assetType ?? '', [...(byType.get(i.assetType ?? '') ?? []), i.assetId!]));
      for (const [type, ids] of byType) {
        const metadata: MetadataInput = {};
        filled.forEach(([name, v]) => {
          const def = defs.get(name);
          if (def?.assetType && def.assetType !== type) return;
          metadata[name] = { [def && localized(def.type) ? lang : '']: v };
        });
        if (!Object.keys(metadata).length) continue;
        const r = await bulk.mutateAsync({ action: 'metadata', ids, metadata });
        count += r.done;
      }
      setApplied(count);
    } catch (e) {
      toast.show((e as Error).message, true);
    }
    setPhase('done');
  };

  const queue = useUploadQueue({
    maxMb: head?.maxUploadMb ?? 0,
    tooLarge: (mb) => d('tooLarge', { mb }),
    onSettled: (_done, _total, items) => void finish(items),
  });

  const add = (list: Staged[]) => {
    const clean = list.filter((s) => !s.file.name.startsWith('.'));
    setStaged((x) => {
      const seen = new Set(x.map((s) => s.key));
      return [...x, ...clean.filter((s) => !seen.has(s.key))];
    });
    if (phase === 'done') reset(false);
  };
  const reset = (clearFiles = true) => {
    queue.clear();
    if (clearFiles) setStaged([]);
    setApplied(null);
    setPhase('pick');
  };
  const start = () => {
    if (!staged.length) return;
    setPhase('upload');
    queue.add(staged.map((s) => ({ file: s.file, path: keepStructure ? s.path : undefined })), folder);
    setStaged([]);
  };

  const total = staged.reduce((n, s) => n + s.file.size, 0);
  const folders = new Set(staged.map((s) => s.path).filter(Boolean)).size;
  const crumbs = head?.folder.crumbs ?? [];
  const where = crumbs.length > 1 ? crumbs.slice(1).map((c) => c.name).join(' / ') : d('all');
  const canUpload = head ? head.canUpload : true;
  const doneCount = queue.items.filter((i) => i.status === 'done').length;
  const step = phase === 'pick' ? (staged.length ? 2 : 1) : 3;

  return (
    <div className="page dam-page dam-up">
      <nav className="dam-crumbs" aria-label={d('folders')}>
        <Link to="/assets">{d('all')}</Link>
        <span className="dam-crumb-sep" aria-hidden>›</span>
        <span aria-current="page">{d('upload')}</span>
      </nav>
      <div className="page-head">
        <div>
          <h1>{d('up.title')}</h1>
          <p className="muted">{d('up.subtitle')}</p>
        </div>
        <div className="head-actions">
          <Link className="btn" to="/assets/fields"><DamIcon name="tag" /> {d('up.manageFields')}</Link>
        </div>
      </div>

      <ol className="dam-steps" aria-label={d('up.title')}>
        {(['files', 'describe', 'upload'] as const).map((s, i) => (
          <li key={s} className={i + 1 < step ? 'is-done' : i + 1 === step ? 'is-current' : ''} aria-current={i + 1 === step ? 'step' : undefined}>
            <span className="dam-step-n">{i + 1 < step ? '✓' : i + 1}</span> {d(`up.step.${s}`)}
          </li>
        ))}
      </ol>

      <div className="dam-up-grid">
        <section className="dam-up-main" aria-label={d('up.step.files')}>
          {phase === 'pick' && (
            <div className={`dam-up-drop${over ? ' is-over' : ''}${canUpload ? '' : ' is-off'}`}
              onDragOver={(e) => { e.preventDefault(); setOver(true); }}
              onDragLeave={() => setOver(false)}
              onDrop={(e) => { e.preventDefault(); setOver(false); if (canUpload) void fromDrop(e.dataTransfer).then(add); }}>
              <span className="dam-up-drop-icon" aria-hidden><DamIcon name="upload" size={28} /></span>
              <strong>{d('up.drop')}</strong>
              <span className="muted small">{d('up.or')}</span>
              <div className="inline">
                <button type="button" className="btn btn-primary" disabled={!canUpload} onClick={() => filesInput.current?.click()}>
                  <DamIcon name="file" /> {d('up.chooseFiles')}
                </button>
                <button type="button" className="btn" disabled={!canUpload} onClick={() => folderInput.current?.click()}>
                  <DamIcon name="folder" /> {d('up.chooseFolder')}
                </button>
              </div>
              {head?.maxUploadMb ? <span className="muted small">{d('up.limit', { mb: head.maxUploadMb })}</span> : null}
              {!canUpload && <span className="form-error">{d('up.noRight')}</span>}
              <input ref={filesInput} type="file" multiple hidden aria-hidden tabIndex={-1}
                onChange={(e) => { add([...(e.target.files ?? [])].map((f) => staged1(f, ''))); e.target.value = ''; }} />
              <input ref={folderInput} type="file" multiple hidden aria-hidden tabIndex={-1}
                {...{ webkitdirectory: '', directory: '' }}
                onChange={(e) => { add([...(e.target.files ?? [])].map((f) => staged1(f, dirname(f.webkitRelativePath)))); e.target.value = ''; }} />
            </div>
          )}

          {phase === 'pick' && staged.length > 0 && (
            <div className="panel dam-up-list">
              <div className="dam-up-list-head">
                <strong>{d('up.ready', { n: staged.length, size: fileSize(total) })}</strong>
                {folders > 0 && <span className="tag">{d('up.folders', { n: folders })}</span>}
                <span className="grow" />
                <label className="check small">
                  <input type="checkbox" checked={keepStructure} onChange={(e) => setKeepStructure(e.target.checked)} disabled={!folders} /> {d('up.keepStructure')}
                </label>
                <button type="button" className="btn btn-sm" onClick={() => setStaged([])}>{d('up.clear')}</button>
              </div>
              <ul>
                {staged.slice(0, SHOWN).map((s) => (
                  <li key={s.key}>
                    <span className="dam-up-ico" aria-hidden><DamIcon name={iconFor(s.file.type)} size={16} /></span>
                    <span className="dam-up-name" title={s.key}>
                      {keepStructure && s.path && <span className="muted">{s.path}/</span>}{s.file.name}
                    </span>
                    <span className="muted small">{fileSize(s.file.size)}</span>
                    <button type="button" className="icon-btn" aria-label={d('up.remove', { name: s.file.name })} onClick={() => setStaged((x) => x.filter((y) => y.key !== s.key))}>
                      <DamIcon name="x" size={14} />
                    </button>
                  </li>
                ))}
                {staged.length > SHOWN && <li className="muted small">+{staged.length - SHOWN}</li>}
              </ul>
            </div>
          )}

          {phase !== 'pick' && (
            <div className="stack">
              <div className="dam-up-summary panel">
                <div>
                  <strong>{d('up.done', { n: doneCount, total: queue.items.length })}</strong>
                  {phase === 'apply' && <p className="muted small">{d('up.applying')}</p>}
                  {phase === 'done' && applied !== null && <p className="muted small">{d('up.applied', { n: applied })}</p>}
                </div>
                <progress max={Math.max(1, queue.items.length)} value={doneCount} aria-label={d('up.done', { n: doneCount, total: queue.items.length })} />
                {phase === 'done' && (
                  <div className="inline">
                    <Link className="btn" to={`/assets?folder=${folder}`}>{d('up.openLibrary')}</Link>
                    <button type="button" className="btn btn-primary" onClick={() => reset()}>{d('up.more')}</button>
                  </div>
                )}
              </div>
              <UploadList queue={queue} />
              {phase === 'done' && doneCount > 0 && (
                <div className="panel dam-up-done">
                  <h2 className="dam-h">{d('up.uploadedTitle')}</h2>
                  <ul>
                    {queue.items.filter((i) => i.status === 'done' && i.assetId).map((i) => (
                      <li key={i.key}>
                        <Link to={`/assets/${i.assetId}`}>{i.path ? `${i.path}/` : ''}{i.name}</Link>
                        <span className="grow" />
                        <Link className="btn btn-sm" to={`/assets/${i.assetId}?edit=1`}>{d('edit')}</Link>
                        <Link className="btn btn-sm" to={`/assets/${i.assetId}?tab=share`}>{d('share')}</Link>
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          )}
        </section>

        <aside className="dam-up-side" aria-label={d('up.step.describe')}>
          <div className="panel dam-up-card">
            <h2 className="dam-h">{d('up.destination')}</h2>
            <div className="dam-up-dest">
              <DamIcon name="folder" />
              <span className="grow" title={where}>{where}</span>
              <button type="button" className="btn btn-sm" disabled={phase !== 'pick'} onClick={() => setPicking(true)}>{d('up.change')}</button>
            </div>
          </div>

          <div className="panel dam-up-card">
            <h2 className="dam-h">{d('up.applyAll')}</h2>
            <p className="muted small">{d('up.applyHint')}</p>
            <label className="field">
              <span>{d('up.language')}</span>
              <select className="input" value={lang} disabled={phase !== 'pick'} onChange={(e) => setLang(e.target.value)}>
                <option value="">{d('allLanguages')}</option>
                {(bootstrap.locales ?? []).map((l) => <option key={l} value={l}>{l.toUpperCase()}</option>)}
              </select>
            </label>
            {fields.map((f) => (
              <div key={f.name} className={`field${f.type === 'checkbox' ? ' field-check' : ''}`}>
                <label htmlFor={`dam-up-${f.name}`}>
                  {metaLabel(f.name, {})}
                  {f.required && <> <span className="dam-req">{d('required')}</span></>}
                </label>
                <MetaInput id={`dam-up-${f.name}`} field={f} value={values[f.name]} disabled={phase !== 'pick'}
                  onChange={(v) => setValues((x) => ({ ...x, [f.name]: v }))} />
              </div>
            ))}
            <TagEditor label={d('up.tags')} value={tags} onChange={setTags} disabled={phase !== 'pick'} />
          </div>

          {phase === 'pick' && (
            <button type="button" className="btn btn-primary dam-up-go" disabled={!staged.length || !canUpload} onClick={start}>
              <DamIcon name="upload" /> {d('up.start', { n: staged.length })}
            </button>
          )}
        </aside>
      </div>

      {picking && (
        <Dialog.Root open onOpenChange={(o) => !o && setPicking(false)}>
          <Dialog.Portal>
            <Dialog.Overlay className="overlay" />
            <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
              <Dialog.Title className="dialog-title">{d('up.pick')}</Dialog.Title>
              <FolderTree current={folder} onOpen={(f) => { setParams({ folder: String(f.id) }, { replace: true }); setPicking(false); }} />
            </Dialog.Content>
          </Dialog.Portal>
        </Dialog.Root>
      )}
    </div>
  );
}

const localized = (type: string) => type === 'input' || type === 'textarea';

function asField(f: MetaFieldDef): MetaField {
  return { name: f.name, type: f.type, editable: true, localized: localized(f.type), group: f.group, description: f.description, options: f.options, required: f.required, values: {} };
}

const staged1 = (file: File, path: string): Staged => ({ key: `${path}/${file.name}/${file.size}`, file, path });
const dirname = (p: string) => p.split('/').slice(0, -1).join('/');

function iconFor(mime: string) {
  if (mime.startsWith('image/')) return 'image';
  if (mime.startsWith('video/')) return 'film';
  return 'file';
}

/** Files from a drop, walking dropped folders; each file keeps the folder it came from. */
async function fromDrop(dt: DataTransfer): Promise<Staged[]> {
  const entries = [...dt.items].map((i) => i.webkitGetAsEntry?.()).filter((e): e is FileSystemEntry => !!e);
  if (!entries.length) return [...dt.files].map((f) => staged1(f, ''));
  const out: Staged[] = [];
  const walk = async (entry: FileSystemEntry, path: string): Promise<void> => {
    if (entry.isFile) {
      const file = await new Promise<File>((res, rej) => (entry as FileSystemFileEntry).file(res, rej));
      out.push(staged1(file, path));
      return;
    }
    const reader = (entry as FileSystemDirectoryEntry).createReader();
    const sub = path ? `${path}/${entry.name}` : entry.name;
    // readEntries hands out at most 100 entries per call
    for (;;) {
      const batch = await new Promise<FileSystemEntry[]>((res, rej) => reader.readEntries(res, rej));
      if (!batch.length) break;
      for (const child of batch) await walk(child, sub);
    }
  };
  for (const e of entries) await walk(e, '');
  return out;
}
