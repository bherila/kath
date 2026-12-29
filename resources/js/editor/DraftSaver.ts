export type SaveResult =
  | { kind: 'saved'; revision: number }
  | { kind: 'conflict' } // The draft changed somewhere else.
  | { kind: 'refused'; message: string } // The server won't take this content.
  | { kind: 'failed'; message: string }; // Worth trying again.

export interface SaveState {
  phase: 'saved' | 'unsaved' | 'saving' | 'conflict' | 'refused' | 'failed';
  message: string;
}

type Send<T> = (content: T, revision: number) => Promise<SaveResult>;

/**
 * Saves shortly after each change, one request at a time. A failed save is tried again
 * until it works. After a conflict it stops, so it never overwrites someone else's work.
 */
export class DraftSaver<T> {
  private state: SaveState = { phase: 'saved', message: '' };
  private readonly listeners = new Set<() => void>();
  private pending: { content: T } | null = null;
  private running: Promise<void> | null = null;
  private timer: ReturnType<typeof setTimeout> | undefined;

  constructor(
    private readonly send: Send<T>,
    private revision: number,
    private readonly delay = 800,
    private readonly retryDelay = 5000,
  ) {}

  readonly subscribe = (listener: () => void): (() => void) => {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  };

  readonly getState = (): SaveState => this.state;

  change(content: T): void {
    this.pending = { content };
    if (this.state.phase === 'conflict') {
      return;
    }
    this.update('unsaved');
    this.schedule(this.delay);
  }

  /** Saves now. Resolves to whether everything is saved. */
  async flush(): Promise<boolean> {
    clearTimeout(this.timer);
    if (this.state.phase === 'conflict') {
      return false;
    }
    this.running ??= this.run().finally(() => {
      this.running = null;
    });
    await this.running;

    return this.pending === null;
  }

  private async run(): Promise<void> {
    while (this.pending !== null) {
      const sending = this.pending;
      this.update('saving');
      const result = await this.send(sending.content, this.revision);

      if (result.kind === 'saved') {
        this.revision = result.revision;
        if (this.pending === sending) {
          this.pending = null;
        }
        continue;
      }
      if (result.kind === 'conflict') {
        this.update('conflict');
        return;
      }
      // Something newer was written meanwhile, and may be fine.
      if (result.kind === 'refused' && this.pending !== sending) {
        continue;
      }
      this.update(result.kind, result.message);
      if (result.kind === 'failed') {
        this.schedule(this.retryDelay);
      }
      return;
    }
    clearTimeout(this.timer);
    this.update('saved');
  }

  private schedule(delay: number): void {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => void this.flush(), delay);
  }

  private update(phase: SaveState['phase'], message = ''): void {
    this.state = { phase, message };
    this.listeners.forEach((listener) => listener());
  }
}
