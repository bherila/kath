import { DraftSaver, type SaveResult } from '@/editor/DraftSaver';

const saved = (revision: number): SaveResult => ({ kind: 'saved', revision });

beforeEach(() => jest.useFakeTimers());
afterEach(() => jest.useRealTimers());

test('several quick changes become one save of the latest', async () => {
  const send = jest.fn().mockResolvedValue(saved(1));
  const saver = new DraftSaver<string>(send, 0);

  saver.change('a');
  saver.change('ab');
  expect(saver.getState().phase).toBe('unsaved');
  await jest.advanceTimersByTimeAsync(800);

  expect(send.mock.calls).toEqual([['ab', 0]]);
  expect(saver.getState().phase).toBe('saved');
});

test('a change made during a save is sent next, with the new revision', async () => {
  const replies: ((result: SaveResult) => void)[] = [];
  const send = jest.fn(() => new Promise<SaveResult>((resolve) => replies.push(resolve)));
  const saver = new DraftSaver<string>(send, 4);

  saver.change('first');
  const done = saver.flush();
  saver.change('second');
  replies[0]?.(saved(5));
  await jest.advanceTimersByTimeAsync(0);
  expect(send.mock.calls).toEqual([['first', 4], ['second', 5]]);

  replies[1]?.(saved(6));
  await expect(done).resolves.toBe(true);
  await jest.advanceTimersByTimeAsync(10_000);
  expect(send).toHaveBeenCalledTimes(2);
  expect(saver.getState().phase).toBe('saved');
});

test('a failed save is tried again until it works', async () => {
  const send = jest.fn().mockResolvedValueOnce({ kind: 'failed', message: 'No connection' }).mockResolvedValue(saved(1));
  const saver = new DraftSaver<string>(send, 0);

  saver.change('text');
  await expect(saver.flush()).resolves.toBe(false);
  expect(saver.getState()).toEqual({ phase: 'failed', message: 'No connection' });

  await jest.advanceTimersByTimeAsync(5000);
  expect(send.mock.calls[1]).toEqual(['text', 0]);
  expect(saver.getState().phase).toBe('saved');
});

test('nothing is sent after a conflict', async () => {
  const send = jest.fn().mockResolvedValue({ kind: 'conflict' });
  const saver = new DraftSaver<string>(send, 0);

  saver.change('mine');
  await expect(saver.flush()).resolves.toBe(false);
  saver.change('mine, later');
  await jest.advanceTimersByTimeAsync(60_000);
  await expect(saver.flush()).resolves.toBe(false);

  expect(send).toHaveBeenCalledTimes(1);
  expect(saver.getState().phase).toBe('conflict');
});

test('refused content is not sent again until it changes', async () => {
  const send = jest.fn().mockResolvedValueOnce({ kind: 'refused', message: 'Too long' }).mockResolvedValue(saved(1));
  const saver = new DraftSaver<string>(send, 0);

  saver.change('long');
  await saver.flush();
  await jest.advanceTimersByTimeAsync(60_000);
  expect(send).toHaveBeenCalledTimes(1);

  saver.change('short');
  await jest.advanceTimersByTimeAsync(800);
  expect(saver.getState().phase).toBe('saved');
});
