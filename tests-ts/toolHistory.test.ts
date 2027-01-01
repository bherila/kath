import { act, renderHook } from '@testing-library/react';

import { settingsFor, useToolHistory } from '@/editor/toolHistory';

afterEach(() => {
  jest.restoreAllMocks();
  localStorage.clear();
});

test('recents keep three distinct block types on this device per editor and site', () => {
  const { result, unmount } = renderHook(() => useToolHistory('editor-a'));
  act(() => {
    for (const componentType of ['File', 'Photo', 'Track', 'Gallery', 'Track']) {
      result.current.onAction({ type: 'insert', componentType, destinationIndex: 0, destinationZone: 'root', id: 'private-id' });
    }
  });
  expect(result.current.history.recent).toEqual(['Track', 'Gallery', 'Photo']);
  expect(localStorage.getItem('recent-blocks:editor-a')).toBe('["Track","Gallery","Photo"]');
  unmount();
  const reopened = renderHook(() => useToolHistory('editor-a'));
  expect(reopened.result.current.history).toEqual({ recent: ['Track', 'Gallery', 'Photo'] });
  expect(renderHook(() => useToolHistory('editor-b')).result.current.history.recent).toEqual([]);
});

test('obsolete preferences and unavailable storage do not break insertion', () => {
  localStorage.setItem('recent-blocks:editor', '["Gone","Gallery",null,"constructor","Gallery"]');
  const { result } = renderHook(() => useToolHistory('editor'));
  expect(result.current.history.recent).toEqual(['Gallery']);
  jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('Storage full'); });
  act(() => {
    result.current.onAction({ type: 'insert', componentType: 'Track', id: 'new', destinationIndex: 0, destinationZone: 'root' });
  });
  expect(result.current.history.inserted).toEqual({ id: 'new', type: 'Track' });
});

test('new media opens Settings, while containers and automatic lists leave the toolbox in place', () => {
  expect(settingsFor('Gallery', true)).toEqual({ plugin: { current: 'fields' }, leftSideBarVisible: true });
  expect(settingsFor('Track', false)).toEqual({ rightSideBarVisible: true });
  expect(settingsFor('Columns', true)).toBeUndefined();
  expect(settingsFor('LatestPosts', false)).toBeUndefined();
});
