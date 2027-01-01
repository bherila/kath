export type SaveResult =
  | { kind: 'saved'; revision: number }
  | { kind: 'conflict' } // The draft changed somewhere else.
  | { kind: 'refused'; message: string } // The server won't take this content.
  | { kind: 'failed'; message: string }; // Worth trying again.

export interface SaveState {
  phase: 'saved' | 'local' | 'unsaved' | 'saving' | 'conflict' | 'refused' | 'failed' | 'storage-error';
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
  private stored = true;
  private conflict = false;
  private closed = false;
  private durable: Promise<boolean> = Promise.resolve(true);
  private timer: ReturnType<typeof setTimeout> | undefined;

  constructor(
    private readonly send: Send<T>,
    private revision: number,
    private readonly delay = 800,
    private readonly retryDelay = 5000,
    private readonly checkpoint?: (content: T, revision: number, dirty: boolean) => Promise<void>,
  ) {}

  readonly subscribe = (listener: () => void): (() => void) => {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  };

  readonly getState = (): SaveState => this.state;

  // After pagehide another tab can own this key. Ignore delayed replies and timers.
  close(): void {
    this.closed = true;
    clearTimeout(this.timer);
  }

  safeToLeave(): boolean {
    return this.stored;
  }

  localContent(): T | undefined {
    return this.pending?.content;
  }

  async resolve(revision: number, keepMine: boolean, serverContent?: T): Promise<boolean> {
    if (!this.conflict || !this.pending || !(await this.durable)) return false;
    if (!keepMine) {
      if (serverContent === undefined || !this.checkpoint) return false;
      await this.checkpoint(serverContent, revision, false);
      this.pending = null;
      this.update('saved');
      return true;
    }
    this.revision = revision;
    this.conflict = false;
    this.change(this.pending.content);
    return this.flush();
  }

  change(content: T): void {
    if (this.closed) return;
    this.pending = { content };
    this.persist(content, true);
    if (this.conflict) {
      return;
    }
    this.update('unsaved');
    this.schedule(this.delay);
  }

  private persist(content: T, dirty: boolean): void {
    const store = this.checkpoint;
    if (!store) return;
    this.stored = false;
    const revision = this.revision;
    const current = this.durable
      .then(() => (this.closed ? undefined : store(content, revision, dirty)))
      .then(
        () => {
          if (this.durable === current) this.stored = true;
          if (this.conflict && this.durable === current) this.update('conflict');
          else if (dirty && this.durable === current && (this.state.phase === 'unsaved' || this.state.phase === 'storage-error')) this.update('local');
          return true;
        },
        () => {
          if (this.durable === current) this.update('storage-error', 'Could not save on this device. Keep this tab open and check storage.');
          return false;
        },
      );
    this.durable = current;
  }

  /** Saves now. Resolves to whether everything is saved. */
  async flush(): Promise<boolean> {
    clearTimeout(this.timer);
    if (this.conflict || this.closed) {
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
      if (this.checkpoint) {
        const writing = this.durable;
        const ok = await writing;
        if (this.closed) return;
        if (writing !== this.durable) continue;
        if (!ok) {
          this.persist(this.pending.content, true);
          this.schedule(this.retryDelay);
          return;
        }
      }
      const sending = this.pending;
      this.update('saving');
      const result = await this.send(sending.content, this.revision);
      if (this.closed) return;

      if (result.kind === 'saved') {
        const base = this.revision;
        this.revision = result.revision;
        // The next edit may already be on disk with the previous base revision.
        const current = this.pending;
        this.persist(current.content, current !== sending);
        if (this.checkpoint && !(await this.durable)) {
          // Retry an unacknowledged save with the same idempotent base.
          if (this.pending === sending) this.revision = base;
          this.schedule(this.retryDelay);
          return;
        }
        if (this.pending === sending) this.pending = null;
        continue;
      }
      if (result.kind === 'conflict') {
        this.conflict = true;
        // A later successful checkpoint will surface the conflict once the edit is safe.
        if (this.stored) this.update('conflict');
        return;
      }
      // Something newer was written meanwhile, and may be fine.
      if (result.kind === 'refused' && this.pending !== sending) {
        continue;
      }
      // Offline, a network failure implies a local copy. A newer edit may lack one.
      if (this.stored) this.update(result.kind, result.message);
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
