import { supportsViewer } from '../viewer';
import { expandTrack } from './expand';
import { drawPlaces, type Place } from './map';

/**
 * Draws a pin for each item of the block's list, which also works without the map.
 * The HTML comes from resources/views/collections/map.blade.php and place.blade.php.
 */
export function showPlaces(block: HTMLElement): () => void {
  const element = block.querySelector<HTMLElement>('.track-map');
  const items = [...block.querySelectorAll<HTMLElement>('[data-at]')];
  if (!element || items.length === 0) return () => {};

  const places = items.map((item): Place => {
    const [lat = 0, lon = 0] = (item.dataset.at ?? '').split(',').map(Number);
    const details = document.createElement('div');
    details.append(...[...item.childNodes].map((node) => node.cloneNode(true)));
    return {
      lat, lon,
      name: item.querySelector('strong')?.textContent ?? '',
      isDone: 'done' in item.dataset,
      details: item.closest('[hidden]') ? undefined : details,
    };
  });
  const remove = drawPlaces(element, places, false);
  const removeExpand = supportsViewer() ? expandTrack(element, null, 'Map') : undefined;
  return () => {
    removeExpand?.();
    remove();
  };
}
