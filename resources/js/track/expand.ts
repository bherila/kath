import { control, viewer } from '../viewer';

/** Move the existing, linked map and chart together, including in older saved HTML. */
export function expandTrack(map: HTMLElement, profile: HTMLElement | null, label = 'Route map and elevation') {
  const open = control('Expand map', () => {
    const area = document.createElement('div');
    area.className = 'expanded-track';
    const places = [map, profile].flatMap((element) => {
      if (!element) return [];
      const placeholder = element.cloneNode(false);
      element.replaceWith(placeholder);
      area.append(element);
      return [{ element, placeholder }];
    });
    const { dialog } = viewer(label, open, () => {
      for (const { element, placeholder } of places) placeholder.parentNode?.replaceChild(element, placeholder);
      open.hidden = false;
    });
    dialog.append(area);
    open.hidden = true;
    dialog.showModal();
  });
  open.className = 'track-expand';
  // Keep clicks, touches and keyboard controls out of Leaflet.
  for (const name of ['mousedown', 'dblclick', 'touchstart', 'click', 'keydown']) {
    open.addEventListener(name, (event) => event.stopPropagation());
  }
  map.append(open);
  return () => open.remove();
}
