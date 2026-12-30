import { fireEvent, render, screen } from '@testing-library/react';

import { MediaPicker } from '@/editor/MediaPicker';
import { configureUploads } from '@/editor/uploads';

const original = globalThis.fetch;

beforeEach(() => {
  configureUploads({ libraryUrl: '/admin/media/pick', photosUrl: '', tracksUrl: '', filesUrl: '', fileTypes: '', maxBytes: 100, maxPhotoSide: 100 });
});

afterEach(() => {
  globalThis.fetch = original;
});

function answer(data: unknown) {
  return Promise.resolve({ ok: true, json: () => Promise.resolve(data) } as Response);
}

test('searches only when opened and reuses the selected key without uploading', async () => {
  const select = jest.fn();
  const photo = { key: 'p', widths: [480], width: 480, height: 320 };
  const fetcher = jest.fn()
    .mockReturnValueOnce(answer({ items: [], more: true }))
    .mockReturnValueOnce(answer({ items: [], more: false }))
    .mockReturnValueOnce(answer({ items: [{ name: 'Ridge.jpg', block: photo }], more: false }));
  globalThis.fetch = fetcher;
  render(<MediaPicker kind="photo" disabled={false} onPick={select} />);
  expect(fetcher).not.toHaveBeenCalled();
  fireEvent.click(screen.getByText('From library'));
  fireEvent.click(await screen.findByText('Next'));
  await screen.findByText('Previous');
  expect(fetcher.mock.calls[1][0]).toContain('page=2');
  fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'Ridge' } });
  fireEvent.click(await screen.findByText('Ridge.jpg'));
  expect(fetcher.mock.calls[2][0]).toBe('/admin/media/pick?kind=photo&q=Ridge&page=1');
  expect(select).toHaveBeenCalledWith(photo);
  expect(screen.queryByRole('searchbox')).not.toBeInTheDocument();
});

test('only fetches track variants after an explicit selection', async () => {
  const select = jest.fn();
  const track = { name: 'Hike.gpx', key: 't', hidden: null, whole: { key: 'w', distance: 10, gain: null, high: null } };
  const fetcher = jest.fn()
    .mockReturnValueOnce(answer({ items: [{ name: track.name, block: { key: 't' }, reuseUrl: '/admin/media/1/track' }], more: false }))
    .mockReturnValueOnce(answer(track));
  globalThis.fetch = fetcher;
  render(<MediaPicker kind="track" disabled={false} onPick={select} />);
  fireEvent.click(screen.getByText('From library'));
  const choice = await screen.findByText(track.name);
  expect(fetcher).toHaveBeenCalledTimes(1);
  fireEvent.click(choice);
  await screen.findByText('From library');
  expect(fetcher.mock.calls[1][0]).toBe('/admin/media/1/track');
  expect(select).toHaveBeenCalledWith(track);
});

test('a failed search cannot insert anything', async () => {
  const select = jest.fn();
  globalThis.fetch = jest.fn().mockResolvedValue({ ok: false });
  render(<MediaPicker kind="file" disabled={false} onPick={select} />);
  fireEvent.click(screen.getByText('From library'));
  expect(await screen.findByRole('alert')).toHaveTextContent('unavailable');
  expect(select).not.toHaveBeenCalled();
});
