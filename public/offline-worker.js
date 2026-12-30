// Only application code is cached here. Never intercept the CMS, media or API.
self.addEventListener('install', (event) => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || request.cache === 'no-store' || url.origin !== self.location.origin || url.search) return;
  const shell = ['/offline.html', '/offline-editor.html', '/reading.webmanifest', '/reading.svg'].includes(url.pathname);
  if (!shell && !url.pathname.startsWith('/build/assets/')) return;
  event.respondWith((async () => {
    for (const cacheName of ['offline-reading', 'offline-writing']) {
      const response = await caches.match(request, { cacheName, ignoreVary: true });
      if (response) return response;
    }
    return fetch(request);
  })());
});
