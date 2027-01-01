export interface Article {
  path: string;
  title: string;
  saved: number;
  body: Part[];
  files: Map<string, ArrayBuffer>;
}

type Part = string | { tag: string; children: Part[]; file?: string; alt?: string; href?: string };
const tags = new Set(
  'article header section div dl dt dd p h1 h2 h3 h4 h5 h6 strong em b i code pre blockquote ol ul li br hr figure figcaption table thead th tbody tr td time span a img details summary'.split(
    ' ',
  ),
);
const photo = /^\/media\/[a-z0-9]{20}\/\d{1,4}\.webp$/;
const track = /^\/tracks\/[a-z0-9]{20}\.gpx$/;

// Parse in an inert template. Store text and a small vocabulary, never a page,
// executable markup, arbitrary attributes or the visitor's logged-in DOM.
export function extract(html: string, path: string): { body: Part[]; title: string; files: Set<string> } {
  const template = document.createElement('template');
  template.innerHTML = html;
  const article = template.content.querySelector('article[data-offline-public]');
  const title = article?.querySelector('h1')?.textContent.trim();
  if (!article || !title) throw new Error('Not a public article');
  const files = new Set<string>();
  function walk(node: Node): Part[] {
    if (node.nodeType === Node.TEXT_NODE) return [node.textContent ?? ''];
    const tag = node.nodeName.toLowerCase();
    if (!tags.has(tag)) return [];
    const element = node as Element;
    if (element.classList.contains('track-map') || element.hasAttribute('hidden')) return [];
    const children = [...node.childNodes].flatMap(walk);
    if (tag === 'img' || tag === 'a') {
      const address = element.getAttribute(tag === 'img' ? 'src' : 'href');
      if (!address) return children;
      const url = URL.parse(address, location.origin + path);
      if (!url || !['http:', 'https:'].includes(url.protocol) || url.username || url.password) return children;
      const local = url.origin === location.origin && !url.search && !url.hash;
      if (local && ((tag === 'img' && photo.test(url.pathname)) || (tag === 'a' && track.test(url.pathname)))) {
        files.add(url.pathname);
        return [{ tag, children, file: url.pathname, alt: element.getAttribute('alt') ?? '' }];
      }
      if (tag === 'img') return children;
      return [{ tag, children, href: url.href }];
    }
    return [{ tag, children }];
  }
  return { body: walk(article), title, files };
}

export async function download(path: string, report: (text: string) => void): Promise<Article> {
  const options = { credentials: 'omit', cache: 'no-store', redirect: 'error' } as const;
  const response = await fetch(path, options);
  if (!response.ok) throw new Error('Unavailable');
  const { body, title, files } = extract(await response.text(), path);
  const bytes = new Map<string, ArrayBuffer>();
  for (const file of files) {
    report(`Saving photos and tracks · ${bytes.size + 1} of ${files.size}`);
    const asset = await fetch(file, { credentials: 'omit', cache: 'no-store', referrerPolicy: 'no-referrer' });
    const type = photo.test(file) ? 'image/webp' : 'application/gpx+xml';
    if (!asset.ok || asset.headers.get('Content-Type')?.split(';')[0] !== type) throw new Error('Missing file');
    bytes.set(file, await asset.arrayBuffer());
  }
  return { path, title, body, saved: Date.now(), files: bytes };
}

export function display(article: Article, urls: string[]): DocumentFragment {
  function render(part: Part): Node {
    if (typeof part === 'string') return document.createTextNode(part);
    const node = document.createElement(tags.has(part.tag) ? part.tag : 'span');
    const bytes = part.file && article.files.get(part.file);
    if (bytes && part.file) {
      // Some WebKit stores cannot persist Blobs. Create them only while reading.
      const type = photo.test(part.file) ? 'image/webp' : 'application/gpx+xml';
      const url = URL.createObjectURL(new Blob([bytes], { type }));
      urls.push(url);
      if (node instanceof HTMLImageElement) {
        node.src = url;
        node.alt = part.alt ?? '';
      } else if (node instanceof HTMLAnchorElement) {
        node.href = url;
        node.download = 'track.gpx';
      }
    } else if (node instanceof HTMLAnchorElement && part.href && /^https?:\/\//i.test(part.href)) {
      node.href = part.href;
    }
    node.append(...part.children.map(render));
    return node;
  }
  const fragment = document.createDocumentFragment();
  fragment.append(...article.body.map(render));
  return fragment;
}
