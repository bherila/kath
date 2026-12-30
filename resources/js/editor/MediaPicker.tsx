import { useEffect, useState } from 'react';

import { type Attachment, type Photo, type Track, uploadSettings } from './uploads';

interface Media {
  photo: Photo;
  file: Attachment;
  track: Track;
}

interface MediaPickerProps<K extends keyof Media> {
  kind: K;
  disabled: boolean;
  onPick: (block: Media[K]) => void;
}

interface Result<K extends keyof Media> {
  items: { name: string; block: Media[K]; reuseUrl?: string }[];
  more: boolean;
}

/** Search only while open. Each block keeps its own caption and description. */
export function MediaPicker<K extends keyof Media>({ kind, disabled, onPick }: MediaPickerProps<K>) {
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Result<K>>();
  const [failed, setFailed] = useState(false);
  const [selecting, setSelecting] = useState(false);
  const busy = disabled || selecting;

  useEffect(() => {
    if (!open) return;
    const controller = new AbortController();
    const timer = setTimeout(() => {
      const params = new URLSearchParams({ kind, q: search, page: String(page) });
      void fetch(`${uploadSettings().libraryUrl}?${params}`, { signal: controller.signal, headers: { Accept: 'application/json' } })
        .then(async (response) => {
          if (!response.ok) throw new Error();
          const data = (await response.json()) as Result<K>;
          if (!controller.signal.aborted) setResult(data);
        })
        .catch(() => {
          if (!controller.signal.aborted) setFailed(true);
        });
    }, search ? 200 : 0);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [kind, open, page, search]);

  function showPage(next: number) {
    setResult(undefined);
    setFailed(false);
    setPage(next);
  }

  async function pick(item: Result<K>['items'][number]) {
    setSelecting(true);
    try {
      let block = item.block;
      if (item.reuseUrl) {
        // The list omits track variants. Load them only for the chosen track.
        const response = await fetch(item.reuseUrl, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        block = (await response.json()) as Media[K];
      }
      onPick(block);
      setOpen(false);
    } catch {
      setFailed(true);
    } finally {
      setSelecting(false);
    }
  }

  return (
    <>
      <button className="upload-button" type="button" disabled={busy} aria-expanded={open} onClick={() => {
        showPage(1);
        setOpen(!open);
      }}>
        {open ? 'Close library' : 'From library'}
      </button>
      {open && (
        <div className="my-2 w-full space-y-2 rounded border border-border p-2">
          <input className="field" type="search" maxLength={200} disabled={busy} value={search} placeholder="Search by name" aria-label="Search by name" onChange={(event) => {
            setSearch(event.target.value);
            showPage(1);
          }} />
          {failed ? <p role="alert">Media unavailable. Reopen the library to retry.</p> : !result ? <p role="status">Loading…</p> : (
            <>
              {!result.items.length && <p role="status">No matches.</p>}
              <div className="max-h-72 overflow-y-auto">
                {result.items.map((item) => (
                  <button type="button" key={item.block.key} disabled={busy} className="flex min-h-11 w-full items-center gap-2 rounded p-2 text-left hover:bg-muted" onClick={() => void pick(item)}>
                    {'widths' in item.block && <img className="size-14 rounded object-cover" src={`/media/${item.block.key}/${item.block.widths[0]}.webp`} alt="" loading="lazy" />}
                    <span className="wrap-anywhere">{item.name}</span>
                  </button>
                ))}
              </div>
              <div className="upload-row">
                {page > 1 && <button className="upload-button" type="button" disabled={busy} onClick={() => showPage(page - 1)}>Previous</button>}
                {result.more && <button className="upload-button" type="button" disabled={busy} onClick={() => showPage(page + 1)}>Next</button>}
              </div>
            </>
          )}
        </div>
      )}
    </>
  );
}
