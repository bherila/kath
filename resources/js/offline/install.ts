interface Chunk {
  file: string;
  css?: string[];
  assets?: string[];
  imports?: string[];
  dynamicImports?: string[];
}

// Cache only the anonymous shell and the hashed build files reachable from its entry points.
// Write the shell last so a failed upgrade leaves the previous working copy in place.
export async function install(editor: boolean): Promise<void> {
  const path = editor ? '/offline-editor.html' : '/offline.html';
  const name = editor ? 'writing' : 'reading';
  await navigator.serviceWorker.register('/offline-worker.js');
  await navigator.serviceWorker.ready;
  const options = { credentials: 'omit', redirect: 'error', cache: 'no-store' } as const;
  const [shell, manifest] = await Promise.all([fetch(path, options), fetch('/build/manifest.json', options)]);
  if (!shell.ok || !manifest.ok) throw new Error('Could not load application');
  const chunks = (await manifest.json()) as Record<string, Chunk>;
  const assets = new Set<string>();
  function visit(id: string): void {
    const chunk = chunks[id];
    if (!chunk) throw new Error('Build is changing');
    if (assets.has(chunk.file)) return;
    assets.add(chunk.file);
    [...(chunk.css ?? []), ...(chunk.assets ?? [])].forEach((file) => assets.add(file));
    chunk.imports?.forEach(visit);
    chunk.dynamicImports?.forEach(visit);
  }
  const entry = editor ? 'resources/js/editor/main.tsx' : 'resources/js/offline/reader.ts';
  visit(entry);
  visit('resources/css/app.css');
  if (!(await shell.clone().text()).includes('/build/' + chunks[entry]?.file)) throw new Error('Build is changing');
  const paths = [...assets].map((file) => '/build/' + file);
  if (!editor) paths.push('/reading.webmanifest', '/reading.svg');
  const cache = await caches.open('offline-' + name);
  const missing = await Promise.all(paths.map(async (url) => ((await cache.match(url)) ? [] : [new Request(url, options)])));
  await cache.addAll(missing.flat());
  await cache.put(path, shell);
  for (const request of await cache.keys()) {
    const old = new URL(request.url).pathname;
    if (old !== path && !paths.includes(old)) await cache.delete(request);
  }
}
