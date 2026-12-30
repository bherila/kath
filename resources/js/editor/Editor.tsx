import { type Content, Puck, type Viewports } from '@puckeditor/core';
import { type ReactNode, useMemo, useRef, useSyncExternalStore } from 'react';

import { config } from './blocks';
import { DraftSaver, type SaveState } from './DraftSaver';
import { type PageTarget, Targets } from './PageLinks';
import { sendDraft } from './sendDraft';
import { type LayoutSettings, SharedContext } from './SharedPart';
import { signStyles } from './signStyles';
import type { TagChoice } from './tagField';
import { TagContext } from './TagInput';
import { toHtml } from './toHtml';
import { TripContext, type TripSettings } from './TripLists';
import { isUploading, useIsUploading } from './uploadProgress';
import type { UploadSettings } from './uploads';

export interface EditorSettings {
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
  saved: 'Draft saved',
  unsaved: 'Saving…',
  saving: 'Saving…',
  conflict: 'This post was changed somewhere else, so saving has stopped. Reload to get the latest draft.',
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
}

export function Editor({ settings, nonce }: EditorProps) {
  const saver = useMemo(() => {
    const created = new DraftSaver<Content>(
      (content, revision) => sendDraft(settings.saveUrl, { blocks: content, html: toHtml(content), revision }),
      settings.revision,
    );
    window.addEventListener('beforeunload', (event) => {
      if (created.getState().phase !== 'saved' || isUploading()) {
        event.preventDefault();
      }
    });
    return created;
  }, [settings]);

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
  return itemSelector ? (
    <>{children}</>
  ) : (
    <p className="editor-help">Drag a block from the left onto the page. Select a block to change it here.</p>
  );
}

interface HeaderActionsProps {
  saver: DraftSaver<Content>;
  settings: EditorSettings;
}

function HeaderActions({ saver, settings }: HeaderActionsProps) {
  const { phase, message } = useSyncExternalStore(saver.subscribe, saver.getState);
  const uploading = useIsUploading();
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
        {message || (uploading && !hasProblem ? 'Uploading…' : PHASE_TEXT[phase])}
      </span>
      <a href={settings.layout.template} className="button-quiet" target="_blank" rel="noopener">
        Edit template ↗
      </a>
      <a href={settings.detailsUrl} className="button-quiet">
        Details
      </a>
      <button type="button" className="button-quiet" disabled={uploading} onClick={() => void preview()}>
        Preview
      </button>
      <button type="button" className="button" disabled={uploading} onClick={() => void review()}>
        Review changes
      </button>
    </div>
  );
}
