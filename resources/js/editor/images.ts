import { explain, type Photo, uploadPhoto, uploadTrack } from './uploads';

interface LibraryItem {
  name: string;
  block: Photo;
}

interface Cover extends Photo {
  alt: string;
  focus: string;
}

function thumbnail(photo: Photo): string {
  return '/media/' + photo.key + '/' + Math.min(...photo.widths) + '.webp';
}

function picker(element: HTMLDetailsElement, choose: (item: LibraryItem) => void) {
  const results = element.querySelector<HTMLElement>('[data-results]')!;
  const search = element.querySelector('input')!;
  const more = element.querySelector('button')!;
  const status = element.querySelector<HTMLElement>('[role=status]')!;
  let page = 0;
  let timer: number;
  let current: AbortController | undefined;

  function cancel() {
    window.clearTimeout(timer);
    current?.abort();
    more.hidden = true;
  }

  async function load(number: number) {
    cancel();
    const controller = new AbortController();
    current = controller;
    if (number === 1) results.replaceChildren();
    status.textContent = 'Looking for images…';
    try {
      const url = new URL(element.dataset.url!);
      url.search = new URLSearchParams({ kind: 'photo', q: search.value, page: String(number) }).toString();
      const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error();
      const data = await response.json() as { items: LibraryItem[]; more: boolean };
      if (controller.signal.aborted) return;
      for (const item of data.items) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'rounded border border-border p-2 text-left text-sm wrap-anywhere hover:bg-muted';
        const image = document.createElement('img');
        image.alt = '';
        image.className = 'mb-2 aspect-video w-full rounded object-cover';
        image.src = thumbnail(item.block);
        button.append(image, item.name);
        button.addEventListener('click', () => {
          element.open = false;
          choose(item);
        });
        results.append(button);
      }
      page = number;
      more.hidden = !data.more;
      status.textContent = results.children.length ? 'Choose an image.' : 'No matching images.';
    } catch {
      if (!controller.signal.aborted) status.textContent = 'Could not load images. Reopen the picker to try again.';
    }
  }

  element.addEventListener('toggle', () => {
    if (element.open) void load(1);
    else cancel();
  });
  search.addEventListener('input', () => {
    cancel();
    results.replaceChildren();
    timer = window.setTimeout(() => void load(1), 250);
  });
  search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
  more.addEventListener('click', () => void load(page + 1));
}

/** Upload a new file. The fieldset is disabled meanwhile, so the form must wait for it. */
function uploader(root: HTMLFieldSetElement, noun: string, send: (file: File) => Promise<void>) {
  const upload = root.querySelector<HTMLInputElement>('[data-upload]')!;
  const message = root.querySelector<HTMLElement>('[data-message]')!;
  let uploading = false;

  root.form!.addEventListener('submit', (event) => {
    if (uploading && root.isConnected) {
      event.preventDefault();
      message.textContent = `Wait for the ${noun} to finish uploading before saving.`;
    }
  });
  upload.addEventListener('change', async () => {
    const file = upload.files?.[0];
    if (!file) return;
    upload.value = '';
    uploading = true;
    root.disabled = true;
    message.textContent = `Preparing and uploading ${noun}…`;
    try {
      await send(file);
    } catch (error) {
      message.textContent = explain(error);
    } finally {
      root.disabled = false;
      uploading = false;
    }
  });
}

function imageUploader(root: HTMLFieldSetElement, choose: (item: LibraryItem) => void) {
  uploader(root, 'image', async (file) => {
    const block = await uploadPhoto(file, {
      photosUrl: root.dataset.url!,
      maxPhotoSide: Number(root.dataset.side),
      maxBytes: Number(root.dataset.bytes),
    });
    root.disabled = false;
    choose({ name: file.name, block });
  });
}

/** A GPX track in a collection field. */
function trackField(root: HTMLFieldSetElement) {
  const library = root.querySelector('select')!;
  uploader(root, 'track', async (file) => {
    const { key, name } = await uploadTrack(file, { tracksUrl: root.dataset.url!, maxBytes: Number(root.dataset.bytes) });
    root.disabled = false;
    library.add(new Option(name, key, false, true));
    root.querySelector('[data-message]')!.textContent = 'Selected ' + name + '.';
    library.focus();
  });
}

/** An image in a collection field. A gallery has one of these for each image. */
function imageField(root: HTMLFieldSetElement) {
  const key = root.querySelector<HTMLInputElement>('[type=hidden]')!;
  const chosen = root.querySelector<HTMLElement>('[data-chosen]')!;
  const preview = chosen.querySelector('img')!;
  const alt = chosen.querySelector('input')!;
  const library = root.querySelector<HTMLDetailsElement>('[data-image-picker]')!;
  const message = root.querySelector<HTMLElement>('[data-message]')!;

  function select(item: LibraryItem | null) {
    key.value = item?.block.key ?? '';
    alt.value = '';
    chosen.hidden = !item;
    preview.hidden = !item;
    if (item) preview.src = thumbnail(item.block);
    chosen.querySelector('[data-name]')!.textContent = item?.name ?? '';
    root.querySelector('.field-error')?.remove();
    message.textContent = item ? 'Selected ' + item.name + '.' : 'Removed. The image stays in the library.';
    (item ? alt : library.querySelector('summary')!).focus();
  }

  chosen.querySelector('[data-clear]')?.addEventListener('click', () => select(null));
  picker(library, select);
  imageUploader(root, select);
}

function tripCover(root: HTMLFieldSetElement, library: HTMLDetailsElement) {
  const key = root.querySelector<HTMLInputElement>('[name="cover[key]"]')!;
  const alt = root.querySelector<HTMLInputElement>('[name="cover[alt]"]')!;
  const radios = root.querySelectorAll<HTMLInputElement>('[type=radio]');
  const selected = root.querySelector<HTMLElement>('[data-selected]')!;
  const crop = root.querySelector<HTMLElement>('[data-crop]')!;
  const preview = root.querySelector<HTMLImageElement>('[data-preview]')!;
  const options = root.querySelector<HTMLElement>('#cover-choices')!;
  const change = root.querySelector<HTMLButtonElement>('[data-change]')!;
  const message = root.querySelector<HTMLElement>('[data-message]')!;
  const changed = root.querySelector<HTMLElement>('[data-changed]')!;
  const names = JSON.parse(root.dataset.names!) as Record<string, string>;
  const published = JSON.parse(root.dataset.published ?? 'null') as Cover | null;

  function update() {
    const focus = root.querySelector<HTMLInputElement>('input:checked')!.value;
    preview.classList.remove('cover-start', 'cover-center', 'cover-end');
    preview.classList.add('cover-' + focus);
    changed.hidden = !root.hasAttribute('data-published') || (
      key.value === (published?.key ?? '') && alt.value === (published?.alt ?? '') && focus === (published?.focus ?? 'center')
    );
  }

  function select(image: Cover | null, announce = true) {
    key.value = image?.key ?? '';
    alt.value = image?.alt ?? '';
    selected.hidden = !image;
    options.hidden = !!image;
    library.open = false;
    change.setAttribute('aria-expanded', 'false');
    const name = names[key.value] ?? (image?.alt || 'Trip image');
    root.querySelector<HTMLElement>('[data-name]')!.textContent = name;
    if (image) {
      preview.src = thumbnail(image);
      crop.hidden = root.hasAttribute('data-no-crop') || image.width * 2 === image.height * 3;
    } else {
      preview.removeAttribute('src');
    }
    const wide = image && image.width * 2 > image.height * 3;
    const labels = wide ? ['Left', 'Center', 'Right'] : ['Top', 'Center', 'Bottom'];
    radios.forEach((radio, i) => {
      radio.checked = radio.value === (image?.focus ?? 'center');
      radio.nextElementSibling!.textContent = labels[i]!;
    });
    update();
    if (announce) {
      message.textContent = image ? 'Selected ' + name + '.' : 'Cover removed. The image stays in the library.';
      (image ? alt : library.querySelector('summary')!).focus();
    }
  }

  change.addEventListener('click', () => {
    options.hidden = !options.hidden;
    change.setAttribute('aria-expanded', String(!options.hidden));
    if (!options.hidden) options.querySelector<HTMLElement>('button, summary')!.focus();
  });
  alt.addEventListener('input', update);
  radios.forEach((radio) => radio.addEventListener('change', update));
  root.querySelector('[data-remove]')!.addEventListener('click', () => select(null));
  root.querySelector('[data-revert]')!.addEventListener('click', () => select(published));
  root.querySelectorAll<HTMLButtonElement>('[data-choice]').forEach((button) => {
    button.addEventListener('click', () => {
      const photo = JSON.parse(button.dataset.choice!) as Cover;
      select({ ...photo, focus: 'center' });
    });
  });
  const use = ({ block, name }: LibraryItem) => {
    names[block.key] = name;
    select({ ...block, alt: '', focus: 'center' });
  };
  picker(library, use);
  imageUploader(root, use);
  select(JSON.parse(root.dataset.initial!) as Cover | null, false);
}

export function initImages() {
  document.querySelectorAll<HTMLFieldSetElement>('[data-image]').forEach(imageField);
  document.querySelectorAll<HTMLFieldSetElement>('[data-track-field]').forEach(trackField);
  document.addEventListener('image-added', (event) => imageField(event.target as HTMLFieldSetElement));

  const library = document.querySelector<HTMLDetailsElement>('#photo-picker');
  if (!library) return;
  const root = document.querySelector<HTMLFieldSetElement>('#trip-cover');
  if (root) return tripCover(root, library);

  const chosen = document.querySelector<HTMLElement>('#chosen-photo')!;
  function select(item: LibraryItem | null) {
    document.querySelector<HTMLInputElement>('[name=preview_key]')!.value = item?.block.key ?? '';
    chosen.querySelector('span')!.textContent = item?.name ?? '';
    if (item) chosen.querySelector('img')!.src = thumbnail(item.block);
    chosen.hidden = !item;
    library!.open = false;
    library!.querySelector('summary')!.focus();
  }
  chosen.querySelector('button')!.addEventListener('click', () => select(null));
  picker(library, select);
}

initImages();
