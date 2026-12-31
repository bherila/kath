import type { Content } from '@puckeditor/core';
import { act, render, screen } from '@testing-library/react';

import { DraftSaver } from '@/editor/DraftSaver';
import type { EditorSettings } from '@/editor/Editor';
import { DraftAlert } from '@/editor/EditorBar';

afterEach(() => jest.restoreAllMocks());

test('offline mode hides network failures but never hides a device write failure', async () => {
  jest.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
  const write = jest.fn().mockResolvedValue(undefined);
  const saver = new DraftSaver<Content>(async () => ({ kind: 'failed', message: 'Offline' }), 1, 800, 5000, write);
  render(<DraftAlert saver={saver} settings={{} as EditorSettings} />);
  await act(async () => {
    saver.change([]);
    await saver.flush();
  });
  expect(screen.queryByRole('alert')).toBeNull();
  write.mockRejectedValue(new Error('Quota exceeded'));
  await act(async () => {
    saver.change([]);
    await saver.flush();
  });
  expect(screen.getByRole('alert')).toHaveTextContent('Could not save on this device');
  saver.close();
});

test('conflicts keep the compare action visible and enable it on reconnect', async () => {
  const online = jest.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
  const saver = new DraftSaver<Content>(async () => ({ kind: 'conflict' }), 1);
  saver.change([]);
  await saver.flush();
  render(<DraftAlert saver={saver} settings={{} as EditorSettings} />);
  const compare = screen.getByRole('button', { name: 'Compare drafts' });
  expect(compare).toBeDisabled();
  online.mockReturnValue(true);
  act(() => { window.dispatchEvent(new Event('online')); });
  expect(compare).toBeEnabled();
  saver.close();
});
