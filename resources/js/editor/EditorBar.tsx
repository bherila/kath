import { type Content, createUsePuck, Render, useGetPuck, type Viewports } from '@puckeditor/core';
import { Icon } from 'bwh-ui';
import { installNavMenu } from 'bwh-ui/nav-menu';
import { type ReactNode, type RefObject, useContext, useEffect, useRef, useState, useSyncExternalStore } from 'react';

import { enabled, getJson } from '../offline/drafts';
import { config } from './blocks';
import type { DraftSaver, SaveState } from './DraftSaver';
import type { EditorSettings } from './Editor';
import { settingsFor, ToolHistoryContext } from './toolHistory';
import { useIsUploading } from './uploadProgress';

const PHASE_TEXT: Record<SaveState['phase'], string> = {
  saved: 'Saved',
  local: 'Saved on this device',
  unsaved: 'Saving…',
  saving: 'Saving…',
  conflict: 'Conflicting changes · Review required',
  refused: '',
  failed: '',
  'storage-error': '',
};

// The widest matches the site's widest layout, so the page is shown larger.
const PHONE_WIDTH = 390;
export const VIEWPORTS = [
  { width: PHONE_WIDTH, height: 'auto', label: 'Phone width', icon: <Draw path="M8 2h8q2 0 2 2v16q0 2-2 2H8q-2 0-2-2V4q0-2 2-2zM12 18h.01" /> },
  { width: 768, height: 'auto', label: 'Tablet width', icon: <Draw path="M6 2h12q2 0 2 2v16q0 2-2 2H6q-2 0-2-2V4q0-2 2-2zM12 18h.01" /> },
  { width: 1056, height: 'auto', label: 'Computer width', icon: <Draw path="M4 3h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V5q0-2 2-2zM8 21h8M12 17v4" /> },
] satisfies Viewports;

// Puck switches from the bottom panel to sidebars at this width.
export const SIDEBAR_WIDTH = 638;

export function previewWidth(screen: number): number {
  if (screen < SIDEBAR_WIDTH) return PHONE_WIDTH;
  const distance = (width: number) => Math.abs(screen - width);
  return VIEWPORTS.reduce((best, next) => (distance(next.width) < distance(best.width) ? next : best)).width;
}

const usePuck = createUsePuck();

interface EditorBarProps {
  saver: DraftSaver<Content>;
  settings: EditorSettings;
}

function useSaveStatus(saver: DraftSaver<Content>) {
  const { phase, message } = useSyncExternalStore(saver.subscribe, saver.getState);
  const online = useOnline();
  const problem = phase === 'storage-error' || phase === 'refused' || phase === 'conflict' || (phase === 'failed' && online);
  const local = phase === 'local' || phase === 'failed';
  const status = !online && local ? 'Offline · Saved here' : !online && phase === 'saved' ? 'Offline' : PHASE_TEXT[phase];
  return { phase, message, online, problem, status };
}

// Puck collapses its entire header when a mobile panel is open.
export function DraftAlert({ saver, settings }: EditorBarProps) {
  const { phase, message, online, problem } = useSaveStatus(saver);
  const dialog = useRef<HTMLDialogElement>(null);
  const [latest, setLatest] = useState<EditorSettings>();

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

  return (
    <>
      {problem && (
        <div className="editor-problem" role="alert">
          <p>{message || PHASE_TEXT[phase]}</p>
          {phase === 'conflict' && (
            <button type="button" className="button" disabled={!online} onClick={() => void compare()}>
              Compare drafts
            </button>
          )}
        </div>
      )}
      <CompareDrafts dialog={dialog} latest={latest} saver={saver} onClose={() => setLatest(undefined)} />
    </>
  );
}

export function EditorBar({ saver, settings }: EditorBarProps) {
  const { phase, online, problem, status: saveStatus } = useSaveStatus(saver);
  const uploading = useIsUploading();
  const [edited, setEdited] = useState(settings.changed ?? false);
  if (!edited && phase !== 'saved') setEdited(true);

  const busy = uploading || phase === 'conflict';
  const status = uploading ? 'Uploading…' : saveStatus;

  async function preview() {
    // Opened before waiting, or the browser would block it as a pop-up.
    const tab = window.open('', '_blank');
    if (await saver.flush()) {
      if (tab) {
        tab.location.href = settings.previewUrl;
      }
    } else {
      tab?.close();
    }
  }

  async function review() {
    if (await saver.flush()) {
      window.location.assign(settings.reviewUrl);
    }
  }

  return (
    <header className="editor-bar">
      <div className="editor-bar-row">
        <div className="editor-bar-start">
          {online && settings.indexUrl && (
            <a href={settings.indexUrl} className="editor-icon" aria-label="Back to the list" title="Back to the list">
              <Icon name="arrow-left" />
            </a>
          )}
          <h1 title={settings.title}>{settings.title}</h1>
          {settings.liveUrl !== undefined && (
            <span className="editor-state">{settings.liveUrl === null ? 'Draft' : edited ? 'Live, with edits' : 'Live'}</span>
          )}
        </div>
        <PageTools />
        <div className="editor-bar-end">
          <span role="status" className="editor-saved">
            {!problem && (
              <>
                {status === 'Saved' && <Icon name="circle-check" />}
                <span className={online ? 'is-usual' : undefined}>{status}</span>
              </>
            )}
          </span>
          {online && (
            <>
              <button type="button" className="button-quiet editor-wide" disabled={busy} onClick={() => void preview()}>
                Preview
              </button>
              <button type="button" className="button" disabled={busy} onClick={() => void review()}>
                Review
              </button>
            </>
          )}
          <MoreMenu settings={settings} online={online}>
            {online && (
              <button type="button" className="editor-narrow" disabled={busy} onClick={() => void preview()}>
                Preview
              </button>
            )}
          </MoreMenu>
        </div>
      </div>
    </header>
  );
}

function useOnline(): boolean {
  return useSyncExternalStore(
    (changed) => {
      window.addEventListener('online', changed);
      window.addEventListener('offline', changed);
      return () => {
        window.removeEventListener('online', changed);
        window.removeEventListener('offline', changed);
      };
    },
    () => navigator.onLine,
  );
}

/** Undo, redo and page widths. */
function PageTools() {
  const dispatch = usePuck((puck) => puck.dispatch);
  const getPuck = useGetPuck();
  const { inserted } = useContext(ToolHistoryContext);

  // Wait for Puck to finish the insert and selection before switching panels.
  useEffect(() => {
    if (!inserted || getPuck().selectedItem?.props.id !== inserted.id) return;
    const ui = settingsFor(inserted.type, window.innerWidth < SIDEBAR_WIDTH);
    if (ui) dispatch({ type: 'setUi', ui, recordHistory: false });
  }, [dispatch, getPuck, inserted]);

  // Keep explicit width choices until the controls disappear or reappear.
  useEffect(() => {
    const layout = window.matchMedia(`(min-width: ${SIDEBAR_WIDTH}px)`);
    function resize() {
      const width = previewWidth(window.innerWidth);
      dispatch({
        type: 'setUi',
        recordHistory: false,
        ui: (ui) => ({
          viewports: { ...ui.viewports, current: { width, height: 'auto' } },
          // The Settings tab exists only on phones. Restore the desktop panels on rotation.
          ...(layout.matches && ui.plugin.current === 'fields'
            ? { plugin: { current: 'blocks' }, leftSideBarVisible: false, rightSideBarVisible: ui.leftSideBarVisible }
            : {}),
        }),
      });
    }
    layout.addEventListener('change', resize);
    return () => layout.removeEventListener('change', resize);
  }, [dispatch]);
  const back = usePuck((puck) => puck.history.back);
  const forward = usePuck((puck) => puck.history.forward);
  const hasPast = usePuck((puck) => puck.history.hasPast);
  const hasFuture = usePuck((puck) => puck.history.hasFuture);
  const viewports = usePuck((puck) => puck.appState.ui.viewports);
  return (
    <div className="editor-bar-middle">
      <button type="button" className="editor-icon" aria-label="Undo" title="Undo" disabled={!hasPast} onClick={() => back()}>
        <Draw path="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3" />
      </button>
      <button type="button" className="editor-icon" aria-label="Redo" title="Redo" disabled={!hasFuture} onClick={() => forward()}>
        <Draw path="m15 14 5-5-5-5M20 9H10a6 6 0 0 0 0 12h3" />
      </button>
      <div className="editor-widths" role="group" aria-label="Page width">
        {VIEWPORTS.map(({ width, label, icon }) => (
          <button
            key={width}
            type="button"
            className="editor-icon"
            aria-label={label}
            title={label}
            aria-pressed={viewports.current.width === width}
            onClick={() =>
              dispatch({ type: 'setUi', ui: { viewports: { ...viewports, current: { width, height: 'auto' } } }, recordHistory: false })
            }
          >
            {icon}
          </button>
        ))}
      </div>
    </div>
  );
}

interface MoreMenuProps {
  settings: EditorSettings;
  online: boolean;
  children: ReactNode;
}

function MoreMenu({ settings, online, children }: MoreMenuProps) {
  const menu = useRef<HTMLDetailsElement>(null);
  const dispatch = usePuck((puck) => puck.dispatch);
  const showsSettings = usePuck((puck) => puck.appState.ui.rightSideBarVisible);
  function close() {
    if (menu.current) menu.current.open = false;
  }
  useEffect(() => {
    if (!menu.current) return;
    const remove = installNavMenu(menu.current);
    // A click on the page being edited lands in its own frame, so this window only loses focus.
    window.addEventListener('blur', close);
    return () => {
      remove();
      window.removeEventListener('blur', close);
    };
  }, []);
  return (
    <details ref={menu} className="editor-more">
      <summary className="editor-icon" aria-label="More" title="More">
        <Draw path="M5 12h.01M12 12h.01M19 12h.01" />
      </summary>
      <div>
        {children}
        {online && (
          <>
            <a href={settings.detailsUrl}>Details</a>
            <a href={settings.layout.template} target="_blank" rel="noopener">
              Edit template ↗
            </a>
            {settings.liveUrl && (
              <>
                <a href={settings.liveUrl} target="_blank" rel="noopener">
                  View live ↗
                </a>
                <a href={`${settings.detailsUrl}#versions`}>Earlier versions</a>
              </>
            )}
          </>
        )}
        {enabled(settings.owner) && <a href="/offline-editor.html">Offline drafts</a>}
        <button
          type="button"
          className="editor-wide"
          onClick={() => {
            dispatch({ type: 'setUi', ui: { rightSideBarVisible: !showsSettings }, recordHistory: false });
            close();
          }}
        >
          {showsSettings ? 'Hide' : 'Show'} block settings
        </button>
      </div>
    </details>
  );
}

interface CompareDraftsProps {
  dialog: RefObject<HTMLDialogElement | null>;
  latest: EditorSettings | undefined;
  saver: DraftSaver<Content>;
  onClose: () => void;
}

function CompareDrafts({ dialog, latest, saver, onClose }: CompareDraftsProps) {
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
  return (
    <dialog
      ref={dialog}
      aria-label="Compare drafts"
      onClose={onClose}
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
        <button type="button" className="button-quiet" onClick={() => dialog.current?.close()}>
          Back to editing
        </button>
        <button type="button" className="button-quiet" onClick={() => void resolve(false)}>
          Use server draft
        </button>
        <button type="button" className="button" onClick={() => void resolve(true)}>
          Keep my changes
        </button>
      </div>
    </dialog>
  );
}

function Draw({ path }: { path: string }) {
  return (
    <svg className="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={path} />
    </svg>
  );
}
