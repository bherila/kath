import { control, viewer } from './viewer';

function linksIn(gallery: Element) {
  return [...gallery.querySelectorAll<HTMLAnchorElement>('figure > a[href]')].filter((link) =>
    /^\/media\/[a-z0-9]{20}\/\d{1,4}\.webp$/.test(link.getAttribute('href') ?? '') && link.querySelector('img'),
  );
}

export function enableGallery(gallery: Element) {
  const links = linksIn(gallery);
  links.forEach((link, index) => {
    link.addEventListener('click', (event) => {
      if (event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
      event.preventDefault();
      showPhoto(links, link, index);
    });
  });
}

function showPhoto(links: HTMLAnchorElement[], trigger: HTMLAnchorElement, start: number) {
  const { dialog, toolbar } = viewer('Photo gallery', trigger);
  const stage = document.createElement('div');
  stage.className = 'viewer-photo';
  const caption = document.createElement('p');
  caption.className = 'viewer-caption';
  const count = document.createElement('span');
  count.setAttribute('aria-live', 'polite');
  let index = start;
  const previous = control('‹ Prev', () => show(index - 1));
  const next = control('Next ›', () => show(index + 1));
  if (links.length > 1) toolbar.prepend(previous, count, next);
  dialog.append(stage, caption);

  // Keep at most the current image and its two neighbors, only while open.
  const photos = new Map<number, HTMLImageElement>();
  function load(at: number) {
    const link = links[at];
    if (!link) return;
    const cached = photos.get(at);
    if (cached) return cached;
    const image = new Image();
    const thumbnail = link.querySelector('img');
    image.alt = thumbnail?.alt ?? '';
    image.draggable = false;
    image.onerror = () => {
      image.onerror = null;
      if (thumbnail) image.src = thumbnail.currentSrc || thumbnail.src;
    };
    image.src = link.href;
    photos.set(at, image);
    return image;
  }

  function show(at: number) {
    const image = load(at);
    if (!image) return;
    index = at;
    count.textContent = `${at + 1} / ${links.length}`;
    caption.textContent = links[at]?.closest('figure')?.querySelector('figcaption')?.textContent ?? '';
    previous.disabled = at === 0;
    next.disabled = at === links.length - 1;
    stage.replaceChildren(image);
    for (const key of photos.keys()) if (Math.abs(key - at) > 1) photos.delete(key);
    load(at - 1);
    load(at + 1);
  }

  dialog.addEventListener('keydown', (event) => {
    if (event.altKey || event.ctrlKey || event.metaKey) return;
    if (event.key === 'ArrowRight') show(index + 1);
    if (event.key === 'ArrowLeft') show(index - 1);
  });
  let finger: Touch | undefined;
  stage.addEventListener('touchstart', ({ touches }) => {
    const first = touches[0];
    finger = touches.length === 1 && first && first.clientX > 28 && first.clientX < window.innerWidth - 28 ? first : undefined;
  }, { passive: true });
  stage.addEventListener('touchcancel', () => { finger = undefined; });
  stage.addEventListener('touchend', ({ changedTouches }) => {
    const last = changedTouches[0];
    if (!finger || !last) return;
    const dx = last.clientX - finger.clientX;
    const dy = last.clientY - finger.clientY;
    finger = undefined;
    if (Math.abs(dx) > 48 && Math.abs(dx) > 1.5 * Math.abs(dy)) show(index + (dx < 0 ? 1 : -1));
  });
  show(start);
  dialog.showModal();
}

document.querySelectorAll('.block-gallery').forEach(enableGallery);
