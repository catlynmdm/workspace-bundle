import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import * as Dialog from '@radix-ui/react-dialog';
import { ApiError } from '../api/client';
import { bootstrap } from '../bootstrap';
import { ErrorState } from '../components/States';
import { Glyph, Tabs, useToast } from '../access/ui';
import { exportUrl, planClass, useDeleteClass, useEditorClass, useEditorClasses, useEditorTypes, useSaveClass } from './api';
import { BackupsPane } from './BackupsPane';
import { CustomLayoutsPane } from './CustomLayoutsPane';
import { DiffDialog } from './DiffDialog';
import { GeneralSettings } from './GeneralSettings';
import { LayoutBuilder } from './LayoutBuilder';
import { PreviewPane } from './PreviewPane';
import { useClassText } from './text';
import { countFields, renames, toDocument, toEditTree } from './tree';
import type { ClassDiff, ClassDocument, DefNode, EditNode } from './types';
import './classes.css';

type Tab = 'layout' | 'general' | 'preview' | 'layouts' | 'backups';
type Reason = 'save' | 'import' | 'restore';

/** Keeps the saved name on fields that exist in the saved class, so a loaded file or backup diffs by name. */
function adopt(node: DefNode, saved: Set<string>): EditNode {
  const strip = (n: EditNode): EditNode => ({
    ...n,
    _origin: n._origin && saved.has(n._origin) ? n._origin : undefined,
    children: n.children?.map(strip),
  });
  return strip(toEditTree(node));
}

function savedNames(node: EditNode): Set<string> {
  const out = new Set<string>();
  const walk = (n: EditNode) => {
    if (n._origin) out.add(n._origin);
    (n.children ?? []).forEach(walk);
  };
  walk(node);
  return out;
}

export function ClassEditorPage() {
  const { id = '' } = useParams();
  const { c } = useClassText();
  const navigate = useNavigate();
  const loaded = useEditorClass(id);
  const types = useEditorTypes();
  const list = useEditorClasses();
  const save = useSaveClass(id);
  const remove = useDeleteClass();
  const toast = useToast();
  const fileInput = useRef<HTMLInputElement>(null);

  const [tab, setTab] = useState<Tab>('layout');
  const [doc, setDoc] = useState<ClassDocument | null>(null);
  const [tree, setTree] = useState<EditNode | null>(null);
  const [snapshot, setSnapshot] = useState('');
  const [reason, setReason] = useState<Reason>('save');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [diff, setDiff] = useState<ClassDiff | null>(null);
  const [planning, setPlanning] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [layoutDirty, setLayoutDirty] = useState(false);

  const reset = (base: ClassDocument) => {
    const t = toEditTree(base.layoutDefinitions);
    setDoc(base);
    setTree(t);
    setSnapshot(JSON.stringify(toDocument(base, t)));
    setReason('save');
    setErrors({});
  };

  useEffect(() => {
    if (loaded.data && (!doc || doc.id !== loaded.data.document.id)) reset(loaded.data.document);
    // only on first load or another class; saves reset explicitly
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [loaded.data]);

  const current = useMemo(() => (doc && tree ? toDocument(doc, tree) : null), [doc, tree]);
  const dirty = !!current && JSON.stringify(current) !== snapshot;
  const writable = loaded.data?.writable ?? false;

  useEffect(() => {
    if (!dirty && !layoutDirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty, layoutDirty]);

  if (loaded.isError) return <div className="page"><ErrorState message={loaded.error.message} onRetry={() => loaded.refetch()} /></div>;
  if (!doc || !tree || !current || !types.data) return <div className="page"><p className="state">{c('common.loading')}</p></div>;

  const objects = list.data?.find((x) => x.id === id)?.objects ?? 0;
  const failed = (e: unknown) => {
    const body = e instanceof ApiError ? (e.body as { errors?: Record<string, string> } | undefined) : undefined;
    if (body?.errors) {
      setErrors(body.errors);
      if (Object.keys(body.errors).some((k) => k.startsWith('layout'))) setTab('layout');
      else if (Object.keys(body.errors).some((k) => k !== '_')) setTab('general');
    }
    toast.show(body?.errors?._ ?? (e as Error).message, true);
  };

  const review = async () => {
    setPlanning(true);
    try {
      const d = await planClass(id, current, renames(tree));
      setErrors({});
      if (d.empty) toast.show(c('editor.nothing'));
      else setDiff(d);
    } catch (e) {
      failed(e);
    } finally {
      setPlanning(false);
    }
  };

  const commit = (confirm: string[]) =>
    save.mutate({ document: current, renames: renames(tree), confirm, reason }, {
      onSuccess: (r) => {
        setDiff(null);
        reset(r.class.document);
        toast.show(c('editor.saved', { name: r.class.document.name }));
      },
      onError: (e) => {
        setDiff(null);
        failed(e);
      },
    });

  const load = (incoming: ClassDocument, why: Reason, message: string) => {
    const next = { ...doc, ...incoming, id: doc.id, name: incoming.name || doc.name, modificationDate: doc.modificationDate };
    setDoc(next);
    setTree(adopt(incoming.layoutDefinitions, savedNames(tree)));
    setReason(why);
    setErrors({});
    toast.show(message);
  };

  const importFile = async (file: File) => {
    try {
      const data = JSON.parse(await file.text()) as ClassDocument;
      if (!data || typeof data !== 'object' || !data.layoutDefinitions) throw new Error('not a class');
      load(data, 'import', c('editor.imported', { file: file.name }));
      setTab('layout');
    } catch {
      toast.show(c('editor.importFailed'), true);
    }
  };

  const generalErrors = Object.fromEntries(Object.entries(errors).filter(([k]) => !k.startsWith('layout')));

  return (
    <div className="page ce-page">
      <div className="page-head">
        <div>
          <Link to="/class-editor" className="ce-back">← {c('editor.back')}</Link>
          <h1 className="ce-title">
            <span className="mono">{doc.name}</span>
            {doc.title && <span className="muted ce-subtitle">{doc.title}</span>}
          </h1>
          <p className="muted small">ID {doc.id} · {countFields(tree)} {c('list.col.fields').toLowerCase()} · {objects} {c('list.col.objects').toLowerCase()}</p>
        </div>
        <div className="head-actions">
          {dirty && <span className="ce-dirty">{c('editor.unsaved')}</span>}
          {dirty && <button type="button" className="btn" onClick={() => loaded.data && reset(loaded.data.document)}>{c('editor.discard')}</button>}
          <a className="btn" href={exportUrl(bootstrap.apiBase, id)} download>{c('editor.export')}</a>
          <button type="button" className="btn" disabled={!writable} onClick={() => fileInput.current?.click()}>{c('editor.import')}</button>
          <input ref={fileInput} type="file" accept="application/json,.json" hidden aria-hidden tabIndex={-1}
            onChange={(e) => { const f = e.target.files?.[0]; if (f) void importFile(f); e.target.value = ''; }} />
          <button type="button" className="icon-btn icon-danger" aria-label={c('editor.delete')} title={c('editor.delete')} disabled={!writable} onClick={() => setDeleting(true)}>
            <Glyph name="bin" />
          </button>
          <button type="button" className="btn btn-primary" disabled={!writable || planning || save.isPending} onClick={review}>
            {save.isPending ? c('editor.saving') : c('editor.save')}
          </button>
        </div>
      </div>

      {!writable && <p className="notice">{c('editor.readonly')}</p>}
      {Object.keys(errors).length > 0 && <p className="banner banner-error" role="alert">{errors._ ?? c('editor.errors')}</p>}

      <div className="panel ce-panel">
        <Tabs label={doc.name} value={tab} onChange={setTab} tabs={[
          { id: 'layout', label: c('tab.layout'), count: countFields(tree) },
          { id: 'general', label: c('tab.general') },
          { id: 'preview', label: c('tab.preview') },
          { id: 'layouts', label: c('tab.layouts') },
          { id: 'backups', label: c('tab.backups') },
        ]} />
        {tab === 'layout' && (
          <LayoutBuilder root={tree} types={types.data.types} classes={types.data.classes} errors={errors} disabled={!writable} onChange={setTree}
            rootSettings={<GeneralSettings doc={doc} errors={generalErrors} disabled={!writable} compact onChange={(patch) => setDoc({ ...doc, ...patch })} />} />
        )}
        {tab === 'general' && <GeneralSettings doc={doc} errors={generalErrors} disabled={!writable} onChange={(patch) => setDoc({ ...doc, ...patch })} />}
        {tab === 'preview' && <PreviewPane classId={id} doc={current} />}
        {tab === 'layouts' && loaded.data && (
          <CustomLayoutsPane classId={id} master={loaded.data.document.layoutDefinitions} classDirty={dirty} types={types.data.types} classes={types.data.classes}
            toast={toast} onDirty={setLayoutDirty} />
        )}
        {tab === 'backups' && <BackupsPane classId={id} onLoad={(d, date) => { load(d, 'restore', c('backups.loaded', { date })); setTab('layout'); }} />}
      </div>

      {diff && <DiffDialog name={doc.name} diff={diff} busy={save.isPending} onClose={() => setDiff(null)} onSave={commit} />}
      {deleting && (
        <DeleteDialog name={doc.name} objects={objects} busy={remove.isPending} error={remove.error?.message}
          onClose={() => setDeleting(false)}
          onConfirm={(confirm) => remove.mutate({ id, confirm }, { onSuccess: () => navigate('/class-editor') })} />
      )}
      {toast.node}
    </div>
  );
}

function DeleteDialog({ name, objects, busy, error, onClose, onConfirm }: { name: string; objects: number; busy: boolean; error?: string; onClose: () => void; onConfirm: (typed: string) => void }) {
  const { c } = useClassText();
  const [typed, setTyped] = useState('');
  return (
    <Dialog.Root open onOpenChange={(o) => !o && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="overlay" />
        <Dialog.Content className="dialog dialog-sm" aria-describedby={undefined}>
          <Dialog.Title className="dialog-title">{c('editor.delete')}</Dialog.Title>
          <p>{c('editor.deleteBody', { name, n: objects })}</p>
          <label className="field">
            <span>{c('editor.deleteConfirm')}</span>
            <input className="input mono" autoFocus value={typed} onChange={(e) => setTyped(e.target.value)} />
          </label>
          {error && <p className="form-error" role="alert">{error}</p>}
          <div className="dialog-actions">
            <button type="button" className="btn" onClick={onClose}>{c('common.cancel')}</button>
            <button type="button" className="btn btn-danger" disabled={typed !== name || busy} onClick={() => onConfirm(typed)}>{c('editor.delete')}</button>
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
