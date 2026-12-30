import '@puckeditor/core/no-external.css';
import 'leaflet/dist/leaflet.css';
import './tags.css';
import './editor.css';

import { createRoot } from 'react-dom/client';

import { copies, type Copy, draftKey, enabled, exclusive, expand, getJson, indexFor, preference, saveLocal, sync } from '../offline/drafts';
import { read } from '../offline/store';
import { Editor, type EditorSettings } from './Editor';
import { signStyles } from './signStyles';
import { configureUploads } from './uploads';

const tag = document.querySelector<HTMLScriptElement>('#editor-settings');
const root = document.querySelector<HTMLElement>('#editor, #offline-editor');

function message(element: HTMLElement, text: string): void {
  const status = element.querySelector('[role=status]') ?? element;
  status.textContent = text;
}

async function openEditor(element: HTMLElement, owner: string, id: number, server?: EditorSettings): Promise<void> {
  const key = draftKey(owner, id);
  const opened = await exclusive(key, async () => {
    const local = await read<Copy>('drafts', key);
    const settings = local && (local.dirty || !server) ? await expand(local, server) : server;
    if (!settings || settings.owner !== owner || settings.id !== id || (!server && !enabled(owner))) {
      message(element, 'No offline copy. Open this post online first.');
      return;
    }
    if (!local?.dirty && server && enabled(owner)) await saveLocal(server, server.blocks, server.revision, false);
    configureUploads(settings.uploads);
    const nonce = tag?.nonce ?? element.nonce;
    signStyles(document, nonce);
    element.id = 'editor';
    element.className = '';
    const react = createRoot(element);
    react.render(<Editor settings={settings} nonce={nonce} recover={!!local?.dirty} />);
    // Hold this document's lock until navigation. A restored page must reacquire it.
    await new Promise<void>((resolve) =>
      window.addEventListener(
        'pagehide',
        () => {
          react.unmount();
          resolve();
        },
        { once: true },
      ),
    );
  });
  if (!opened) message(element, 'This draft is open or syncing in another tab. Close it there and reload.');
}

async function library(element: HTMLElement, owner: string): Promise<void> {
  const list = document.createElement('ul');
  list.className = 'my-6 divide-y divide-border';
  element.append(list);
  async function render(): Promise<void> {
    const rows = await copies(owner);
    if (!enabled(owner)) return;
    list.replaceChildren();
    for (const row of rows.sort((a, b) => a.title.localeCompare(b.title))) {
      const item = document.createElement('li');
      item.className = 'py-3';
      const link = document.createElement('a');
      link.className = 'link';
      link.href = '#' + row.id;
      link.textContent = row.title;
      item.append(link, row.dirty ? ' · ' + (row.problem || 'Saved on device') : '');
      list.append(item);
    }
  }
  await render();
  const refresh = async () => {
    try {
      await sync(owner, (text) => message(element, text));
      await render();
    } catch {
      message(element, 'Unable to sync. Check your connection or sign in again.');
    }
  };
  window.addEventListener('online', () => void refresh());
  await refresh();
}

async function start(element: HTMLElement): Promise<void> {
  let server = tag ? (JSON.parse(tag.text) as EditorSettings) : undefined;
  const owner = server?.owner ?? localStorage.getItem(preference);
  if (!owner) {
    message(element, 'Sign in and enable offline editing from Posts or Pages on this device.');
    return;
  }
  window.addEventListener('storage', (event) => {
    if (event.key === preference && !enabled(owner)) location.replace('/admin/posts');
  });
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) location.reload();
  });
  window.addEventListener('hashchange', () => location.reload());
  if (server && localStorage.getItem(preference) && !enabled(owner)) localStorage.removeItem(preference);
  const id = server?.id ?? Number(location.hash.slice(1));
  if (!server && navigator.onLine) {
    try {
      const entries = await indexFor(owner);
      const current = entries.find((entry) => entry.id === id);
      if (current) {
        const fresh = await getJson<Copy>(current.url);
        if (fresh.owner !== owner || fresh.id !== id) throw new Error('Editor identity changed');
        server = await expand(fresh);
      }
    } catch (error) {
      // Wi-Fi without internet may still report online. Never fall back on an HTTP denial.
      if (!(error instanceof TypeError || (error instanceof DOMException && error.name === 'TimeoutError'))) {
        message(element, 'Sign in again with the original editor account to continue.');
        return;
      }
    }
  }
  if (id) {
    void openEditor(element, owner, id, server).catch(() => message(element, 'Editor unavailable. Check browser storage and reload.'));
    const refresh = () => {
      void sync(owner, () => {}).catch(() => undefined);
    };
    window.addEventListener('online', refresh);
    if (enabled(owner)) refresh();
  } else {
    await library(element, owner);
  }
}

if (root) void start(root).catch(() => message(root, 'Could not open storage. Check this browser’s site settings.'));
