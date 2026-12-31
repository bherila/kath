import { supportsViewer } from '../viewer';
import { expandTrack } from './expand';
import { drawMap, type TrackMap } from './map';
import { drawProfile } from './profile';
import { fetchTrack } from './track';

/**
 * Draws the map and elevations into a track block. The HTML around them comes from
 * resources/js/editor/blocks.tsx. Returns a function that takes them away again.
 */
export function showTrack(block: HTMLElement, isPreview = false): () => void {
  const mapElement = block.querySelector<HTMLElement>('.track-map');
  const profileElement = block.querySelector<HTMLElement>('.track-profile');
  let map: TrackMap | undefined;
  let removeProfile: (() => void) | undefined;
  let removeExpand: (() => void) | undefined;
  let isGone = false;

  void (async () => {
    try {
      const lines = await fetchTrack(block.dataset.track ?? '');
      if (isGone || !mapElement) {
        return;
      }
      map = drawMap(mapElement, lines, isPreview);
      if (!isPreview && supportsViewer()) {
        removeExpand = expandTrack(mapElement, profileElement);
      }
      removeProfile = profileElement ? drawProfile(profileElement, lines, map.mark) : undefined;
    } catch {
      const note = block.querySelector('.track-note');
      if (note) {
        note.textContent = 'The map could not be loaded. Reload the page to try again.';
        note.classList.add('is-problem');
      }
    }
  })();

  return () => {
    isGone = true;
    removeExpand?.();
    removeProfile?.();
    map?.remove();
  };
}
