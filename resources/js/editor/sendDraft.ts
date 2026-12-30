import { csrfToken } from './csrfToken';
import type { SaveResult } from './DraftSaver';

export async function sendDraft(
  url: string,
  draft: { owner: string; id: number; blocks: unknown; html: string; revision: number },
): Promise<SaveResult> {
  if (!navigator.onLine) return { kind: 'failed', message: 'Saved on this device · Offline' };
  try {
    return await put(url, draft);
  } catch {
    return { kind: 'failed', message: 'Saved on this device · Waiting for connection' };
  }
}

async function put(url: string, draft: { revision: number }): Promise<SaveResult> {
  const response = await fetch(url, {
    signal: AbortSignal.timeout(30000),
    redirect: 'error',
    method: 'PUT',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() },
    body: JSON.stringify(draft),
  });

  if (response.ok) {
    const { revision } = (await response.json()) as { revision: number };
    if (revision !== draft.revision + 1) throw new Error('Unexpected save response');
    return { kind: 'saved', revision };
  }
  if (response.status === 409) {
    return { kind: 'conflict' };
  }
  if (response.status === 401 || response.status === 403 || response.status === 419) {
    return { kind: 'failed', message: 'Saved on this device · Sign in again in another tab to sync.' };
  }
  if (response.status === 422) {
    const { message } = (await response.json()) as { message: string };
    return { kind: 'refused', message: `Saved locally only. ${message}` };
  }
  if (response.status === 413) {
    return { kind: 'refused', message: 'Saved locally only. This post is too long.' };
  }

  return { kind: 'failed', message: 'Saved locally · Server unavailable. Trying again.' };
}
