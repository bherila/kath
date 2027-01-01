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
  expect(send.mock.calls).toEqual([
    ['first', 4],
    ['second', 5],
  ]);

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

test('a draft is durable before sending, including edits arriving during an earlier request', async () => {
  const events: string[] = [];
  const replies: ((result: SaveResult) => void)[] = [];
  const saver = new DraftSaver<string>(
    (content, revision) => {
      events.push('send ' + content + revision);
      return new Promise((resolve) => replies.push(resolve));
    },
    1,
    800,
    5000,
    async (content, revision, dirty) => {
      events.push((dirty ? 'local ' : 'clean ') + content + revision);
    },
  );
  saver.change('a');
  await jest.advanceTimersByTimeAsync(800);
  saver.change('b');
  await jest.advanceTimersByTimeAsync(1);
  expect(events).toEqual(['local a1', 'send a1', 'local b1']);
  replies[0]?.(saved(2));
  await jest.advanceTimersByTimeAsync(1);
  expect(events.slice(-2)).toEqual(['local b2', 'send b2']);
  replies[1]?.(saved(3));
  await jest.advanceTimersByTimeAsync(1);
  expect(events.at(-1)).toBe('clean b3');
  expect(saver.getState().phase).toBe('saved');
});

test('a failed device write never claims a local save or sends uncommitted changes', async () => {
  const send = jest.fn().mockResolvedValue(saved(1));
  const saver = new DraftSaver<string>(send, 0, 800, 5000, async () => {
    throw new Error('full');
  });
  saver.change('text');
  await expect(saver.flush()).resolves.toBe(false);
  expect(send).not.toHaveBeenCalled();
  expect(saver.getState().phase).toBe('storage-error');
  expect(saver.safeToLeave()).toBe(false);
  expect(saver.getState().message).toContain('device');
});

test('continued edits during a conflict stay local until the reviewed revision is explicitly chosen', async () => {
  const send = jest.fn().mockResolvedValueOnce({ kind: 'conflict' }).mockResolvedValue(saved(5));
  const store = jest.fn().mockResolvedValue(undefined);
  const saver = new DraftSaver<string>(send, 1, 800, 5000, store);
  saver.change('first');
  await saver.flush();
  saver.change('combined');
  await jest.advanceTimersByTimeAsync(6000);
  expect(store).toHaveBeenLastCalledWith('combined', 1, true);
  expect(send).toHaveBeenCalledTimes(1);
  await expect(saver.resolve(4, true)).resolves.toBe(true);
  expect(send).toHaveBeenLastCalledWith('combined', 4);
  expect(store).toHaveBeenLastCalledWith('combined', 5, false);
});

test('a reply after leaving the editor cannot clear work from the next tab', async () => {
  let reply: (result: SaveResult) => void = () => {};
  const send = jest.fn(
    () =>
      new Promise<SaveResult>((resolve) => {
        reply = resolve;
      }),
  );
  const store = jest.fn().mockResolvedValue(undefined);
  const saver = new DraftSaver<string>(send, 1, 800, 5000, store);
  saver.change('old');
  await jest.advanceTimersByTimeAsync(800);
  saver.close();
  reply(saved(2));
  await jest.advanceTimersByTimeAsync(1000);
  expect(store.mock.calls).toEqual([['old', 1, true]]);
});

test.each(['failed', 'conflict'] as const)('a late %s response cannot hide a newer device write failure', async (kind) => {
  const replies: ((result: SaveResult) => void)[] = [];
  const store = jest.fn().mockResolvedValueOnce(undefined).mockRejectedValueOnce(new Error('full')).mockResolvedValue(undefined);
  const saver = new DraftSaver<string>(() => new Promise((resolve) => replies.push(resolve)), 1, 800, 5000, store);
  saver.change('first');
  await jest.advanceTimersByTimeAsync(800);
  saver.change('second');
  await jest.advanceTimersByTimeAsync(1);
  expect(saver.getState().phase).toBe('storage-error');

  replies[0]?.(kind === 'failed' ? { kind, message: 'No connection' } : { kind });
  await jest.advanceTimersByTimeAsync(1);
  expect(saver.getState().phase).toBe('storage-error');
  expect(saver.safeToLeave()).toBe(false);

  saver.change('third');
  await jest.advanceTimersByTimeAsync(1);
  expect(saver.safeToLeave()).toBe(true);
  expect(saver.getState().phase).toBe(kind === 'conflict' ? 'conflict' : 'local');
});
