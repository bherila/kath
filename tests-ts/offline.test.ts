import { display, download, extract } from '@/offline/article';
import { type Copy, draftKey, expand } from '@/offline/drafts';

test('preview and login HTML are never eligible for reader storage', () => {
  expect(() => extract('<article><h1>Preview</h1></article>', '/example')).toThrow();
  expect(() => extract('<form><input name="password"></form>', '/example')).toThrow();
});

test('only reader media and explicitly downloadable tracks enter the saved copy', () => {
  const key = 'abcdefghijklmnopqrst';
  const data = extract(
    `
    <aside>private toolbar</aside>
    <article data-offline-public><h1>Trail</h1>
    <script>private script</script><form>private form</form>
    <img src="https://remote.example.test/media/${key}/400.webp">
    <img src="/media/${key}/400.webp" onerror="private handler">
    <div data-track="hidden"><p class="track-map">private map</p></div>
    <ul hidden><li>private pin</li></ul><details><summary>List of places</summary><ul><li>Elbert</li></ul></details>
    <a href="javascript:alert(1)">Read</a><a href="/tracks/${key}.gpx">Download</a>
    <a href="/info">More</a><p>First day</p></article>`,
    '/story',
  );
  expect([...data.files]).toEqual([`/media/${key}/400.webp`, `/tracks/${key}.gpx`]);
  const fragment = display({ ...data, path: '/story', saved: 1, files: new Map() }, []);
  expect(fragment.textContent).toContain('First day');
  expect(fragment.querySelector('details summary + ul')?.textContent).toBe('Elbert');
  expect(JSON.stringify(data.body)).not.toMatch(/private|javascript|remote/);
  expect(fragment.querySelector('a[href]')?.getAttribute('href')).toBe(location.origin + '/info');
});

test('copies are account-specific and the shared trip list excludes the current document', async () => {
  expect(draftKey('first', 7)).not.toBe(draftKey('second', 7));
  expect(draftKey('first', 7)).not.toBe(draftKey('first', 8));
  const copy = { id: 7, tripLists: { related: ['local'] } } as Copy;
  const settings = await expand(copy, { tripLists: { trips: [{ id: '7' }, { id: '8' }] } } as Copy);
  expect(settings.tripLists.trips).toEqual([{ id: '8' }]);
  expect(settings.tripLists.related).toEqual(['local']);
});

test('the reader saves portable bytes rather than Blob objects in IndexedDB', async () => {
  const original = globalThis.fetch;
  const key = '/media/abcdefghijklmnopqrst/400.webp';
  const bytes = new ArrayBuffer(4);
  const site = jest
    .fn()
    .mockResolvedValueOnce({
      ok: true,
      text: async () => `<article data-offline-public><h1>Trip</h1><img src="${key}"></article>`,
    })
    .mockResolvedValueOnce({
      ok: true,
      headers: { get: () => 'image/webp' },
      arrayBuffer: async () => bytes,
      blob: async () => new Blob([bytes]),
    });
  globalThis.fetch = site;
  try {
    const copy = await download('/story', () => {});
    expect(copy.files.get(key)).toBe(bytes);
    expect(site).toHaveBeenNthCalledWith(1, '/story', expect.objectContaining({ credentials: 'omit' }));
    expect(site).toHaveBeenNthCalledWith(2, key, expect.objectContaining({ credentials: 'omit' }));
  } finally {
    globalThis.fetch = original;
  }
});
