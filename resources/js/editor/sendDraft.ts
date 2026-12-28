import type { SaveResult } from './DraftSaver';

/** The token Laravel keeps in a cookie, read each time because signing in again changes it. */
function csrfToken(): string {
  const cookie = document.cookie.split('; ').find((pair) => pair.startsWith('XSRF-TOKEN='));
  return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

export async function sendDraft(url: string, draft: { blocks: unknown; html: string; revision: number }): Promise<SaveResult> {
  let response: Response;
  try {
    response = await fetch(url, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() },
      body: JSON.stringify(draft),
    });
  } catch {
    return { kind: 'failed', message: 'Not saved: no connection. Trying again.' };
  }

  if (response.ok) {
    const { revision } = (await response.json()) as { revision: number };
    return { kind: 'saved', revision };
  }
  if (response.status === 409) {
    return { kind: 'conflict' };
  }
  if (response.status === 401 || response.status === 403 || response.status === 419) {
    return { kind: 'failed', message: 'Not saved: you’re signed out. Sign in again in another tab and keep this one open.' };
  }
  if (response.status === 422) {
    const { message } = (await response.json()) as { message: string };
    return { kind: 'refused', message: `Not saved. ${message}` };
  }
  if (response.status === 413) {
    return { kind: 'refused', message: 'Not saved. This post is too long.' };
  }

  return { kind: 'failed', message: 'Not saved: the site had a problem. Trying again.' };
}
