import type { Content } from '@puckeditor/core';

import type { EditorSettings } from '../editor/Editor';
import { sendDraft } from '../editor/sendDraft';
import { keys, read, remove, write } from './store';

export const preference = 'offline-editor-owner';
export interface Copy extends EditorSettings {
  dirty: boolean;
  problem?: string;
}
interface Entry {
  id: number;
  url: string;
  revision: number;
}
type Catalog = Pick<EditorSettings, 'targets' | 'tripLists'>;
interface Index {
  catalog: Catalog;
  owner: string;
  entries: Entry[];
}

export function draftKey(owner: string, id: number): string {
  return owner + ':' + id;
}

export function enabled(owner: string): boolean {
  return localStorage.getItem(preference) === owner;
}

export async function copies(owner: string): Promise<Copy[]> {
  const names = (await keys('drafts')).filter((key) => key.startsWith(owner + ':'));
  const rows = await Promise.all(names.map((key) => read<Copy>('drafts', key)));
  return rows.filter((copy): copy is Copy => copy?.owner === owner);
}

export function saveLocal(settings: EditorSettings, blocks: Content, revision: number, dirty: boolean): Promise<void> {
  const key = draftKey(settings.owner, settings.id);
  if (!dirty && !enabled(settings.owner)) return remove('drafts', key);
  const tripLists = { ...settings.tripLists, trips: [] };
  return write('drafts', key, { ...settings, targets: [], tripLists, blocks, revision, dirty, problem: '' });
}

export async function expand(copy: EditorSettings, server?: EditorSettings): Promise<EditorSettings> {
  const catalog = server ?? (await read<Catalog>('drafts', 'catalog:' + copy.owner));
  if (!catalog) return copy;
  const trips = catalog.tripLists.trips.filter((trip) => trip.id !== String(copy.id));
  return { ...copy, targets: catalog.targets, tripLists: { ...catalog.tripLists, trips, related: copy.tripLists.related } };
}

export async function push(settings: EditorSettings, blocks: Content, revision: number) {
  const { owner, id, saveUrl } = settings;
  try {
    const { toHtml } = await import('../editor/toHtml');
    return await sendDraft(saveUrl, { owner, id, blocks, html: toHtml(blocks), revision });
  } catch {
    return { kind: 'failed', message: 'Saved locally · Could not prepare sync. Reload when online.' } as const;
  }
}

export async function getJson<T>(url: string): Promise<T> {
  const response = await fetch(url, {
    headers: { Accept: 'application/json' },
    cache: 'no-store',
    redirect: 'error',
    signal: AbortSignal.timeout(20000),
  });
  if (!response.ok) throw new Error('Sign in and try again.');
  return response.json() as Promise<T>;
}

export async function indexFor(owner: string): Promise<Entry[]> {
  const index = await getJson<Index>('/admin/offline');
  if (index.owner !== owner) throw new Error('Sign in with the original editor account.');
  if (enabled(owner)) await write('drafts', 'catalog:' + owner, index.catalog);
  return index.entries;
}

// Only one tab at a time may edit, refresh or acknowledge a particular copy.
export async function exclusive(key: string, run: () => Promise<void>): Promise<boolean> {
  return navigator.locks.request('draft:' + key, { ifAvailable: true }, async (lock) => {
    if (!lock) return false;
    await run();
    return true;
  });
}

async function reconcile(owner: string, id: number, entry?: Entry): Promise<void> {
  const key = draftKey(owner, id);
  const copy = await read<Copy>('drafts', key);
  if (copy?.dirty) {
    if (!entry) {
      await write('drafts', key, { ...copy, problem: 'Deleted on the server. Local copy retained.' });
      return;
    }
    const result = await push(copy, copy.blocks, copy.revision);
    if (result.kind !== 'saved') {
      const problem = result.kind === 'conflict' ? 'Conflict · Review required' : result.message;
      await write('drafts', key, { ...copy, problem });
      return;
    }
    await saveLocal(copy, copy.blocks, result.revision, false);
    return;
  }
  if (!entry || !enabled(owner)) {
    if (copy) await remove('drafts', key);
    return;
  }
  if (copy && copy.revision >= entry.revision) return;
  const settings = await getJson<EditorSettings>(entry.url);
  if (settings.owner !== owner || settings.id !== id) throw new Error('Editor identity changed');
  if (enabled(owner)) await saveLocal(settings, settings.blocks, settings.revision, false);
}

export async function sync(owner: string, progress: (message: string) => void): Promise<void> {
  if (!navigator.onLine) {
    progress('Offline · Changes will sync when you reconnect.');
    return;
  }
  const entries = await indexFor(owner);
  const index = new Map(entries.map((entry) => [entry.id, entry]));
  const local = await copies(owner);
  const ids = new Set(local.filter((row) => row.dirty).map((row) => row.id));
  const revisions = new Map(local.map((copy) => [copy.id, copy.revision]));
  for (const copy of local) {
    if (!enabled(owner) || !index.has(copy.id)) ids.add(copy.id);
  }
  if (enabled(owner)) {
    for (const entry of entries) {
      if (revisions.get(entry.id) !== entry.revision) ids.add(entry.id);
    }
  }
  let count = 0;
  let busy = 0;
  for (const id of ids) {
    progress(`Syncing ${++count} of ${ids.size}…`);
    if (!(await exclusive(draftKey(owner, id), () => reconcile(owner, id, index.get(id))))) busy++;
  }
  const remaining = (await copies(owner)).filter((row) => row.dirty).length;
  progress(
    remaining
      ? `${remaining} local draft(s) awaiting sync or review.`
      : busy
        ? 'Open drafts sync in their editor tabs.'
        : enabled(owner)
          ? `${entries.length} posts and pages synced.`
          : 'Drafts synced.',
  );
}

export async function clearCopies(owner: string): Promise<void> {
  localStorage.removeItem(preference);
  await remove('drafts', 'catalog:' + owner);
  for (const copy of await copies(owner)) {
    const key = draftKey(owner, copy.id);
    await exclusive(key, () => reconcileClean(key));
  }
}

async function reconcileClean(key: string): Promise<void> {
  if (!(await read<Copy>('drafts', key))?.dirty) await remove('drafts', key);
}
