import { type Content, Puck, Render, type Viewports } from '@puckeditor/core';
import { type ReactNode, useEffect, useMemo, useRef, useState, useSyncExternalStore } from 'react';

import { enabled, getJson, push, saveLocal } from '../offline/drafts';
import { BlockPresets } from './BlockPresets';
import { config } from './blocks';
import { DraftSaver, type SaveState } from './DraftSaver';
import { type PageTarget, Targets } from './PageLinks';
import { type LayoutSettings, SharedContext } from './SharedPart';
import { signStyles } from './signStyles';
import type { TagChoice } from './tagField';
import { TagContext } from './TagInput';
import { TripContext, type TripSettings } from './TripLists';
import { isUploading, useIsUploading } from './uploadProgress';
import type { UploadSettings } from './uploads';

export interface EditorSettings {
  owner: string;
  id: number;
  editorUrl: string;
  title: string;
  blocks: Content;
  revision: number;
  saveUrl: string;
  previewUrl: string;
  detailsUrl: string;
  reviewUrl: string;
  uploads: UploadSettings;
  targets: PageTarget[];
  tags: TagChoice[];
  tripLists: TripSettings;
  layout: LayoutSettings;
}

const PHASE_TEXT: Record<SaveState['phase'], string> = {
  saved: 'Saved to server',
  local: 'Saved on this device',
  unsaved: 'Saving…',
  saving: 'Syncing…',
  conflict: 'Conflicting changes · Review required',
  refused: '',
  failed: '',
};

// The desktop width matches the site's widest layout, so the page is shown larger.
const VIEWPORTS: Viewports = [
  { width: 390, height: 'auto', label: 'Phone', icon: 'Smartphone' },
  { width: 768, height: 'auto', label: 'Tablet', icon: 'Tablet' },
  { width: 1056, height: 'auto', label: 'Desktop', icon: 'Monitor' },
];

interface EditorProps {
  settings: EditorSettings;
  nonce: string | undefined;
  recover: boolean;
}

export function Editor({ settings, nonce, recover }: EditorProps) {
  const saver = useMemo(
    () =>
      new DraftSaver<Content>(
        (content, revision) => push(settings, content, revision),
        settings.revision,
        800,
        5000,
        (content, revision, dirty) => saveLocal(settings, content, revision, dirty),
      ),
    [settings],
  );

  useEffect(() => {
    if (recover) saver.change(settings.blocks);
    function leaving(event: BeforeUnloadEvent) {
      if (!saver.safeToLeave() || isUploading()) event.preventDefault();
    }
    function reconnect() {
      void saver.flush();
    }
    window.addEventListener('beforeunload', leaving);
    window.addEventListener('online', reconnect);
    return () => {
      saver.close();
      window.removeEventListener('beforeunload', leaving);
      window.removeEventListener('online', reconnect);
    };
  }, [recover, saver, settings]);

  // Puck also reports changes that aren't to the content, such as selecting a block.
  const last = useRef(JSON.stringify(settings.blocks));
  const onChange = ({ content }: { content: Content }) => {
    const next = JSON.stringify(content);
    if (next !== last.current) {
      last.current = next;
      saver.change(content);
    }
  };

  const overrides = useMemo(
    () => ({
      headerActions: () => <HeaderActions saver={saver} settings={settings} />,
      fields: SettingsPanel,
      // The page being edited sits in a frame with its own document.
      iframe: ({ children, document: canvas }: CanvasProps) => {
        if (canvas) {
          signStyles(canvas, nonce);
          canvas.documentElement.classList.toggle('dark', document.documentElement.classList.contains('dark'));
          canvas.documentElement.dataset.accent = document.documentElement.dataset.accent ?? 'forest';
        }
        return <>{children}</>;
      },
    }),
    [saver, settings, nonce],
  );
  const data = useMemo(() => ({ root: {}, content: settings.blocks }), [settings]);

  return (
    <Targets.Provider value={settings.targets}>
      <TripContext.Provider value={settings.tripLists}>
        <SharedContext.Provider value={settings.layout}>
          <TagContext.Provider value={settings.tags}>
            <Puck config={config} data={data} onChange={onChange} overrides={overrides} viewports={VIEWPORTS} headerTitle={settings.title} />
          </TagContext.Provider>
        </SharedContext.Provider>
      </TripContext.Provider>
    </Targets.Provider>
  );
}

interface CanvasProps {
  children: ReactNode;
  document?: Document;
}

interface SettingsPanelProps {
  children: ReactNode;
  itemSelector?: unknown;
}

function SettingsPanel({ children, itemSelector }: SettingsPanelProps) {
  return itemSelector ? <><BlockPresets />{children}</> : <p className="editor-help">Drag a block from the left onto the page. Select a block to change it here.</p>;
}

interface HeaderActionsProps {
  saver: DraftSaver<Content>;
  settings: EditorSettings;
}

function HeaderActions({ saver, settings }: HeaderActionsProps) {
  const { phase, message } = useSyncExternalStore(saver.subscribe, saver.getState);
  const uploading = useIsUploading();
  const [online, setOnline] = useState(navigator.onLine);
  const [latest, setLatest] = useState<EditorSettings>();
  const dialog = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    function update() {
      setOnline(navigator.onLine);
    }
    window.addEventListener('online', update);
    window.addEventListener('offline', update);
    return () => {
      window.removeEventListener('online', update);
      window.removeEventListener('offline', update);
    };
  }, []);
  async function compare() {
    try {
      const server = await getJson<EditorSettings>(settings.editorUrl);
      if (server.owner !== settings.owner || server.id !== settings.id) throw new Error('Different draft');
      setLatest(server);
      dialog.current?.showModal();
    } catch {
      alert('Unable to load this draft. Check your connection and sign-in. Your local copy is kept.');
    }
  }
  async function resolve(mine: boolean) {
    if (
      !latest ||
      !confirm(mine ? 'Replace the reviewed server draft body with your local changes?' : 'Discard your local changes and use the server draft?')
    )
      return;
    try {
      if (await saver.resolve(latest.revision, mine, latest.blocks)) location.reload();
      else dialog.current?.close();
    } catch {
      alert('Could not update device storage. Your local changes are kept.');
    }
  }
  const hasProblem = phase === 'conflict' || phase === 'refused' || phase === 'failed';

  const preview = async () => {
    // Opened before waiting, or the browser would block it as a pop-up.
    const tab = window.open('', '_blank');
    if (await saver.flush()) {
      if (tab) {
        tab.location.href = settings.previewUrl;
      }
    } else {
      tab?.close();
    }
  };

  const review = async () => {
    if (await saver.flush()) {
      window.location.assign(settings.reviewUrl);
    }
  };

  return (
    <div className="editor-actions">
      <span role="status" className={hasProblem ? 'editor-problem' : 'editor-status'}>
        {message ||
          (uploading && !hasProblem ? 'Uploading…' : !online && phase === 'saved' ? 'Offline · Up to date on this device' : PHASE_TEXT[phase])}
      </span>
      {phase === 'conflict' && (
        <button type="button" className="button" disabled={!online} onClick={() => void compare()}>
          Compare drafts
        </button>
      )}
      <dialog
        ref={dialog}
        aria-label="Compare drafts"
        onClose={() => setLatest(undefined)}
        className="m-auto max-h-[85vh] w-full max-w-5xl overflow-auto rounded-lg bg-background p-6 text-foreground"
      >
        <h2 className="text-xl font-semibold">Compare drafts</h2>
        <p className="my-3">Choose the body to keep, or go back to combine edits manually. Publishing is separate.</p>
        {latest && (
          <div className="grid gap-6 md:grid-cols-2">
            <section className="min-w-0">
              <h3 className="mb-3 font-semibold">On this device</h3>
              <Render config={config} data={{ root: {}, content: saver.localContent() ?? [] }} />
            </section>
            <section className="min-w-0">
              <h3 className="mb-3 font-semibold">On the server · Revision {latest.revision}</h3>
              <Render config={config} data={{ root: {}, content: latest.blocks }} />
            </section>
          </div>
        )}
        <div className="sticky bottom-0 flex flex-wrap gap-3 bg-background py-3">
          <button className="button-quiet" onClick={() => dialog.current?.close()}>
            Back to editing
          </button>
          <button className="button-quiet" onClick={() => void resolve(false)}>
            Use server draft
          </button>
          <button className="button" onClick={() => void resolve(true)}>
            Keep my changes
          </button>
        </div>
      </dialog>
      {enabled(settings.owner) && (
        <a href="/offline-editor.html" className="button-quiet">
          Offline drafts
        </a>
      )}
      {online && (
        <>
          <a href={settings.layout.template} className="button-quiet" target="_blank" rel="noopener">
            Edit template ↗
          </a>
          <a href={settings.detailsUrl} className="button-quiet">
            Details
          </a>
          <button type="button" className="button-quiet" disabled={uploading || phase === 'conflict'} onClick={() => void preview()}>
            Preview
          </button>
          <button type="button" className="button" disabled={uploading || phase === 'conflict'} onClick={() => void review()}>
            Review changes
          </button>
        </>
      )}
    </div>
  );
}
