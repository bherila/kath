import { installNavigation } from 'bwh-ui/nav-menu';

import { clearCopies, copies, enabled, preference, sync } from './drafts';
import { install } from './install';

const owner = document.querySelector<HTMLMetaElement>('meta[name="draft-owner"]')?.content;
const controls = document.getElementById('offline-controls');
const toggle = document.querySelector<HTMLButtonElement>('#offline-toggle');
const link = document.getElementById('offline-link');
const status = document.getElementById('sync-status');

function report(text: string): void {
  if (status) status.textContent = text;
}

async function start(account: string): Promise<void> {
  const previous = localStorage.getItem(preference);
  if (previous && previous !== account) await clearCopies(previous);
  const logout = document.querySelector<HTMLFormElement>('form[action$="/logout"]');
  logout?.addEventListener('submit', (event) => {
    event.preventDefault();
    void clearCopies(account).finally(() => logout.submit());
  });

  function buttons(): void {
    if (!controls || !toggle || !link) return;
    controls.hidden = false;
    toggle.textContent = enabled(account) ? 'Disable offline editing' : 'Enable offline editing';
    link.hidden = !enabled(account);
  }
  buttons();

  let running = false;
  async function refresh(): Promise<void> {
    if (running) return;
    running = true;
    try {
      if (enabled(account) || (await copies(account)).length) await sync(account, report);
    } catch {
      report('Sync incomplete. Check your connection, sign-in and device storage. Local changes are kept.');
    } finally {
      running = false;
    }
  }

  toggle?.addEventListener('click', async () => {
    toggle.disabled = true;
    try {
      if (enabled(account)) {
        await clearCopies(account);
        report('Offline editing disabled. Unsynced changes are kept until saved.');
      } else {
        if (
          !confirm(
            'Save every post and page, including private drafts, in this browser? Only do this on a trusted device. Anyone using this browser profile can access the copies while offline.',
          )
        )
          return;
        report('Preparing the editor…');
        await install(true);
        localStorage.setItem(preference, account);
        await refresh();
      }
    } catch {
      report('Could not prepare offline editing. Check your connection and storage, then try again.');
    } finally {
      buttons();
      toggle.disabled = false;
    }
  });
  window.addEventListener('online', () => void refresh());
  window.addEventListener('storage', buttons);
  if (enabled(account) && controls && navigator.onLine) void install(true).catch(() => report('Could not update the offline editor.'));
  await refresh();
}

installNavigation();

if (owner && navigator.locks && 'indexedDB' in window && 'serviceWorker' in navigator) {
  void start(owner).catch(() => report('Offline storage unavailable.'));
}
