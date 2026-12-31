import { type PointerEvent, useId } from 'react';

import blocks from './blocks.json';

interface GalleryControlsProps {
  index: number;
  src: string;
  focus: string | undefined;
  onFocus: (position: string) => void;
  move: (from: number, to: number) => void;
}

// Capture on the grip only. The rest of the field stays scrollable on touch screens.
function drag(event: PointerEvent<HTMLElement>, from: number, move: GalleryControlsProps['move']) {
  if (!event.isPrimary || event.button !== 0) return;
  const grip = event.currentTarget;
  const list = grip.closest('ol');
  if (!list) return;
  const rows = [...list.children];
  const id = event.pointerId;
  grip.setPointerCapture(id);
  let to = from;
  let y = event.clientY;
  let frame = 0;
  let scroller: HTMLElement | null = list.parentElement;
  while (scroller && !['auto', 'scroll'].includes(getComputedStyle(scroller).overflowY)) scroller = scroller.parentElement;

  function update() {
    if (!grip.isConnected) return;
    if (scroller) {
      const bounds = scroller.getBoundingClientRect();
      if (y < bounds.top + 42) scroller.scrollTop -= 10;
      if (y > bounds.bottom - 42) scroller.scrollTop += 10;
    }
    const over = rows.findIndex((row) => row.getBoundingClientRect().bottom > y);
    const next = over === -1 ? rows.length - 1 : over;
    if (next !== to) {
      rows[to]?.classList.remove('drop-before', 'drop-after');
      to = next;
      if (to !== from) rows[to]?.classList.add(to < from ? 'drop-before' : 'drop-after');
    }
    frame = requestAnimationFrame(update);
  }

  grip.onpointermove = (e) => { if (e.pointerId === id) y = e.clientY; };
  grip.onpointerup = (e) => {
    if (e.pointerId !== id) return;
    finish();
    move(from, to);
  };
  function finish() {
    cancelAnimationFrame(frame);
    rows[to]?.classList.remove('drop-before', 'drop-after');
    grip.onpointermove = grip.onpointerup = grip.onlostpointercapture = null;
  }
  grip.onlostpointercapture = finish;
  frame = requestAnimationFrame(update);
}

export function GalleryControls({ index, src, focus = 'center', onFocus, move }: GalleryControlsProps) {
  const name = useId();
  return (
    <div className="gallery-controls">
      <div className="gallery-grip" aria-hidden="true" onPointerDown={(event) => drag(event, index, move)}>⠿ Drag photo {index + 1}</div>
      <div className="gallery-focus" role="radiogroup" aria-label={`Crop focus for photo ${index + 1}`}>
        <img src={src} alt="" draggable={false} />
        <div>
          {blocks.Gallery.fields.photos.focus.map((position) => (
            <input key={position} type="radio" name={name} aria-label={position.replace('-', ' ')} checked={focus === position} onChange={() => onFocus(position)} />
          ))}
        </div>
      </div>
      <p className="field-hint">Choose where to focus when Cover crops this photo.</p>
    </div>
  );
}
