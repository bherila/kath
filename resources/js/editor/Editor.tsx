import { type Content, Puck, type UiState } from '@puckeditor/core';
import { type ReactNode, useEffect, useMemo, useRef, useState } from 'react';

import { push, saveLocal } from '../offline/drafts';
import { BlockPresets } from './BlockPresets';
import { config } from './blocks';
import { DraftSaver } from './DraftSaver';
import { DraftAlert, EditorBar, previewWidth, VIEWPORTS } from './EditorBar';
import { type PageTarget, Targets } from './PageLinks';
import { type LayoutSettings, SharedContext } from './SharedPart';
import { signStyles } from './signStyles';
import type { TagChoice } from './tagField';
import { TagContext } from './TagInput';
import { Toolbox } from './Toolbox';
import { ToolHistoryContext, useToolHistory } from './toolHistory';
import { TripContext, type TripSettings } from './TripLists';
import { isUploading } from './uploadProgress';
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
  /** Older offline copies don't have these three. */
  indexUrl?: string;
  liveUrl?: string | null;
  changed?: boolean;
  uploads: UploadSettings;
  targets: PageTarget[];
  tags: TagChoice[];
  tripLists: TripSettings;
  layout: LayoutSettings;
}

const LABELS = { 'plugin-blocks': 'Toolbox', 'plugin-fields': 'Settings' };

/** Puck's own row of page widths is hidden, because the bar has them. */
function startingView(): Partial<UiState> {
  const width = previewWidth(window.innerWidth);
  return { viewports: { current: { width, height: 'auto' }, controlsVisible: false, options: [] } };
}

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
      header: () => <EditorBar saver={saver} settings={settings} />,
      drawer: Toolbox,
      // Marks where a dragged block will land.
      drawerItem: ({ name }: { name: string }) => <p className="block-empty">{name}</p>,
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
  const [view] = useState(startingView);
  const { history, onAction } = useToolHistory(settings.owner);

  return (
    <Targets.Provider value={settings.targets}>
      <TripContext.Provider value={settings.tripLists}>
        <SharedContext.Provider value={settings.layout}>
          <TagContext.Provider value={settings.tags}>
            <div className="editor-shell">
              <DraftAlert saver={saver} settings={settings} />
              <div className="editor-workspace">
                <ToolHistoryContext.Provider value={history}>
                  <Puck
                    height="100%"
                    config={config}
                    data={data}
                    onChange={onChange}
                    onAction={onAction}
                    overrides={overrides}
                    viewports={VIEWPORTS}
                    ui={view}
                    dictionary={LABELS}
                  />
                </ToolHistoryContext.Provider>
              </div>
            </div>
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
  return itemSelector ? <><BlockPresets />{children}</> : <p className="editor-help">Click a block in the toolbox to add it, or drag it onto the page. Select a block to change it here.</p>;
}
