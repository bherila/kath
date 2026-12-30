import '@/editor/images';

import { fireEvent, screen, waitFor } from '@testing-library/react';

import { uploadPhoto } from '@/editor/uploads';

jest.mock('@/editor/uploads', () => ({ ...jest.requireActual('@/editor/uploads'), uploadPhoto: jest.fn() }));

const original = globalThis.fetch;
const photo = { key: 'ridge', width: 1200, height: 800, widths: [480, 1200] };

const field = (name: string) => `
  <fieldset data-image data-url="/admin/photos" data-side="100" data-bytes="100">
    <input type="hidden" name="${name}[key]" value="">
    <p class="field-error">Old problem</p>
    <div data-chosen hidden><img alt=""><p data-name></p><button type="button" data-clear>Remove</button><input aria-label="Description" name="${name}[alt]"></div>
    <details data-image-picker data-url="http://localhost/admin/media/pick"><summary>Choose</summary><input type="search"><p role="status"></p><div data-results></div><button type="button" hidden>Show more</button></details>
    <label>Upload <input type="file" data-upload></label>
    <p data-message></p>
  </fieldset>`;

const value = (name: string) => document.querySelector<HTMLInputElement>(`[name="${name}[key]"]`)!.value;

beforeEach(() => {
  document.body.innerHTML = `<form>${field('photo')}</form>`;
  document.querySelector('[data-image]')!.dispatchEvent(new CustomEvent('image-added', { bubbles: true }));
});

afterEach(() => {
  globalThis.fetch = original;
});

test('an image is chosen by its picture, described and removed', async () => {
  globalThis.fetch = jest.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ items: [{ name: 'Ridge.jpg', block: photo }], more: false }) });
  document.querySelector('details')!.open = true;
  fireEvent.click(await screen.findByText('Ridge.jpg', { selector: 'button' }));

  expect(value('photo')).toBe('ridge');
  expect(document.querySelector('[data-chosen] img')!.getAttribute('src')).toBe('/media/ridge/480.webp');
  expect(screen.getByLabelText('Description')).toHaveFocus();
  expect(screen.queryByText('Old problem')).toBeNull();

  fireEvent.click(screen.getByText('Remove'));
  expect(value('photo')).toBe('');
  expect(document.querySelector('[data-chosen]')).not.toBeVisible();
});

test('saving waits for an upload, then uses it', async () => {
  let finish: (value: typeof photo) => void = () => {};
  jest.mocked(uploadPhoto).mockReturnValue(new Promise((resolve) => { finish = resolve; }));
  fireEvent.change(screen.getByLabelText('Upload'), { target: { files: [new File(['x'], 'New.jpg')] } });

  expect(fireEvent.submit(document.querySelector('form')!)).toBe(false);
  expect(screen.getByText(/Wait for the image/)).toBeInTheDocument();
  finish(photo);
  await waitFor(() => expect(value('photo')).toBe('ridge'));
  expect(document.querySelector<HTMLFieldSetElement>('[data-image]')!.disabled).toBe(false);
  expect(screen.getByText('New.jpg')).toBeInTheDocument();
});
