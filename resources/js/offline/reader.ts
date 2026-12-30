import { type Article, display, download } from './article';
import { install } from './install';
import { keys, read, remove, write } from './store';

const button = document.querySelector<HTMLButtonElement>('#save-article');
const status = document.getElementById('reader-status');
const library = document.getElementById('library');
const urls: string[] = [];

if (button && status && 'serviceWorker' in navigator && 'indexedDB' in window) {
  button.hidden = false;
  const report = (text: string) => {
    status.textContent = text;
  };
  button.addEventListener('click', async () => {
    button.disabled = true;
    report('Preparing offline copy…');
    try {
      await install(false);
      const article = await download(location.pathname, report);
      await write('articles', article.path, article);
      button.textContent = 'Update offline copy';
      report('Saved to the offline library on this device.');
    } catch {
      report('Download incomplete. Check your connection and storage. Any earlier copy is unchanged.');
    } finally {
      button.disabled = false;
    }
  });
}

function link(text: string, href: string): HTMLAnchorElement {
  const anchor = document.createElement('a');
  anchor.className = 'link';
  anchor.textContent = text;
  anchor.href = href;
  return anchor;
}

async function show(element: HTMLElement): Promise<void> {
  urls.splice(0).forEach((url) => URL.revokeObjectURL(url));
  const path = decodeURIComponent(location.hash.slice(1));
  const article = path && (await read<Article>('articles', path));
  if (article) {
    element.replaceChildren(link('← Offline library', '/offline.html'), display(article, urls));
    return;
  }
  const title = document.createElement('h1');
  title.className = 'page-title';
  title.textContent = 'Offline library';
  const help = document.createElement('p');
  help.className = 'my-4';
  help.textContent = 'Use “Save for offline reading” on a story to keep it here with its photos and downloadable tracks.';
  const list = document.createElement('ul');
  list.className = 'my-6 divide-y divide-border';
  element.replaceChildren(title, help, link('Back to site', '/'), list);
  for (const key of await keys('articles')) {
    const copy = await read<Article>('articles', key);
    if (!copy) continue;
    const item = document.createElement('li');
    item.className = 'flex flex-wrap items-center gap-3 py-4';
    const forget = document.createElement('button');
    forget.className = 'button-quiet ml-auto';
    forget.textContent = 'Remove';
    forget.addEventListener('click', async () => {
      if (!confirm('Remove this offline copy?')) return;
      await remove('articles', key);
      item.remove();
    });
    item.append(link(copy.title, '#' + encodeURIComponent(key)), new Date(copy.saved).toLocaleDateString(), forget);
    list.append(item);
  }
}

if (library) {
  function refresh(element: HTMLElement): void {
    void show(element).catch(() => {
      element.textContent = 'Could not read the offline library. Check browser storage.';
    });
  }
  window.addEventListener('hashchange', () => refresh(library));
  refresh(library);
}
