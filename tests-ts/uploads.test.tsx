import type { Content } from '@puckeditor/core';

import { defaultProps, definitions } from '@/editor/fields';
import { toHtml } from '@/editor/toHtml';
import { isUploading, runUploads } from '@/editor/uploadProgress';
import { fitWithin, formatSize } from '@/editor/uploads';

const photo = { key: 'k', width: 2000, height: 1500, widths: [480, 960, 1600, 2000] };

function page(content: Content): HTMLElement {
  const element = document.createElement('div');
  element.innerHTML = toHtml(content);
  return element;
}

test('photos are fitted to the size limit, never enlarged', () => {
  expect(fitWithin({ width: 3024, height: 4032 }, 2560)).toEqual({ width: 1920, height: 2560 });
  expect(fitWithin({ width: 800, height: 600 }, 2560)).toEqual({ width: 800, height: 600 });
  expect(fitWithin({ width: 20000, height: 3 }, 2560)).toEqual({ width: 2560, height: 1 });
});

test('file sizes read naturally', () => {
  expect([10, 2048, 1024 * 1024 * 2, 1024 * 1024 * 1.25].map(formatSize)).toEqual(['1 KB', '2 KB', '2 MB', '1.3 MB']);
});

test('a photo offers every size, with its text beside it', () => {
  const content = [{ type: 'Markdown', props: { id: 'a', text: 'Beside' } }];
  const element = page([{ type: 'Photo', props: { id: 'p', photo, alt: ' A ridge ', caption: 'June', position: 'left', size: 'small', content } }]);

  const image = element.querySelector('.block-photo.is-left.is-small img');
  expect(image?.getAttribute('src')).toBe('/media/k/1600.webp');
  expect(image?.getAttribute('srcset')).toBe('/media/k/480.webp 480w, /media/k/960.webp 960w, /media/k/1600.webp 1600w, /media/k/2000.webp 2000w');
  expect(image?.getAttribute('alt')).toBe('A ridge');
  expect(element.querySelector('figcaption')?.textContent).toBe('June');
  expect(element.querySelector('.block-photo-text')?.textContent).toBe('Beside');
});

test('gallery photos open the largest copy, and always have a name', () => {
  const item = { photo, alt: '', caption: '' };
  const element = page([{ type: 'Gallery', props: { id: 'g', layout: 'two', photos: [{ ...item, alt: 'A lake' }, item] } }]);

  expect([...element.querySelectorAll('a')].map((link) => link.getAttribute('href'))).toEqual(['/media/k/2000.webp', '/media/k/2000.webp']);
  expect([...element.querySelectorAll('img')].map((image) => image.getAttribute('alt'))).toEqual(['A lake', 'Photo 2']);
});

test.each(['two', 'three'])('galleries %s across default to cover and can show whole photos in their thumbnails', (layout) => {
  const gallery = (fit?: string) => page([{ type: 'Gallery', props: { id: 'g', layout, fit, photos: [{ photo, alt: 'Lake', caption: 'June' }] } }]);

  expect(defaultProps(definitions.Gallery).fit).toBe('cover');
  expect(gallery().innerHTML).toBe(gallery('cover').innerHTML);
  expect(gallery().querySelector('.is-contain')).toBeNull();
  const contained = gallery('contain');
  expect(contained.querySelector(`.block-gallery.is-${layout}.is-contain img`)?.getAttribute('alt')).toBe('Lake');
  expect(contained.querySelector('a')?.getAttribute('href')).toBe('/media/k/2000.webp');
  expect(contained.querySelector('figcaption')?.textContent).toBe('June');
});

test('stacked photos keep their natural proportions regardless of the thumbnail choice', () => {
  const photos = [{ photo, alt: 'Lake', caption: '' }];
  const element = page([{ type: 'Gallery', props: { id: 'g', layout: 'one', fit: 'contain', photos } }]);

  expect(element.querySelector('.block-gallery.is-one img')).not.toBeNull();
  expect(element.querySelector('.is-contain')).toBeNull();
});

test('only cropped gallery thumbnails use the chosen focus', () => {
  const gallery = (ratio: string, fit = 'cover') => page([{ type: 'Gallery', props: {
    id: 'g', layout: 'three', ratio, fit, photos: [{ photo, alt: '', caption: '', focus: 'top-right' }],
  } }]);

  expect(gallery('wide').querySelector('.shape-wide .focus-top-right img')).not.toBeNull();
  expect(gallery('landscape', 'contain').querySelector('.focus-top-right')).toBeNull();
  expect(gallery('natural').querySelector('.shape-natural img')).not.toBeNull();
  expect(gallery('natural').querySelector('.focus-top-right')).toBeNull();
});

test('a file link says what it is', () => {
  const file = { key: 'k', name: 'Packing list.pdf', size: 2048 };
  const link = (text: string) => page([{ type: 'File', props: { id: 'f', file, text } }]);

  expect(link('').textContent).toBe('Packing list.pdf (PDF, 2 KB)');
  expect(link('What I packed').querySelector('a')?.textContent).toBe('What I packed');
});

test('unfinished photo, gallery and file blocks publish nothing visible', () => {
  const element = page([
    { type: 'Photo', props: { id: 'p', photo: null, alt: '', caption: '', position: 'above', size: 'large', content: [] } },
    { type: 'Gallery', props: { id: 'g', layout: 'two', photos: [] } },
    { type: 'File', props: { id: 'f', file: null, text: '' } },
  ]);

  expect(element.textContent).toBe('');
  expect(element.querySelector('img, a, ul')).toBeNull();
});

test('one failed upload does not stop the others', async () => {
  const done: string[] = [];
  const files = ['a', 'bad', 'c'].map((name) => new File([], name));

  const running = runUploads(
    'block/photos',
    files,
    async ({ name }) => {
      await Promise.resolve();
      if (name === 'bad') {
        throw new Error(name);
      }
      done.push(name);
    },
    String,
  );
  expect(isUploading()).toBe(true);
  await running;

  expect(done).toEqual(['a', 'c']);
  expect(isUploading()).toBe(false);
});
