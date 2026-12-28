import { useSyncExternalStore } from 'react';

/*
 * Kept outside the fields, because a field disappears when another block is selected
 * and its upload carries on.
 */

interface Progress {
  waiting: number;
  problem: string;
}

const IDLE: Progress = { waiting: 0, problem: '' };
const progress = new Map<string, Progress>();
const listeners = new Set<() => void>();

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

function read(target: string): Progress {
  return progress.get(target) ?? IDLE;
}

function update(target: string, change: Partial<Progress>): void {
  progress.set(target, { ...read(target), ...change });
  listeners.forEach((listener) => listener());
}

export function isUploading(): boolean {
  return [...progress.values()].some(({ waiting }) => waiting > 0);
}

export function useIsUploading(): boolean {
  return useSyncExternalStore(subscribe, isUploading);
}

export function useProgress(target: string): Progress {
  return useSyncExternalStore(subscribe, () => read(target));
}

/** Handles the files in order, one at a time. One that fails does not stop the rest. */
export async function runUploads(target: string, files: File[], upload: (file: File) => Promise<void>, explain: (error: unknown) => string): Promise<void> {
  update(target, { waiting: read(target).waiting + files.length, problem: '' });
  for (const file of files) {
    try {
      await upload(file);
    } catch (error) {
      update(target, { problem: explain(error) });
    }
    update(target, { waiting: read(target).waiting - 1 });
  }
}
