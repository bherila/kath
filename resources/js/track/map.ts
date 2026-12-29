import * as L from 'leaflet';

import type { Line, Spot } from './track';

/*
 * To use another map service, change these and app/Csp/MapImages.php. Its terms decide
 * what the credit must say.
 */
const TILES = 'https://tile.opentopomap.org/{z}/{x}/{y}.png';
const MAX_ZOOM = 17;
const CREDIT =
  'Map data: © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, SRTM | Map style: © <a href="https://opentopomap.org">OpenTopoMap</a> (<a href="https://creativecommons.org/licenses/by-sa/3.0/">CC-BY-SA</a>)';

export interface TrackMap {
  /** Shows a dot at this place, or none. */
  mark: (spot: Spot | undefined) => void;
  remove: () => void;
}

export function drawMap(element: HTMLElement, lines: Line[], isPreview: boolean): TrackMap {
  // With a finger, dragging scrolls the page and pinching moves the map.
  const hasMouse = window.matchMedia('(pointer: fine)').matches;
  const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const map = L.map(element, {
    maxZoom: MAX_ZOOM,
    // The page should scroll past the map, not get stuck in it.
    scrollWheelZoom: false,
    dragging: !isPreview && hasMouse,
    touchZoom: !isPreview,
    doubleClickZoom: !isPreview,
    boxZoom: !isPreview,
    keyboard: !isPreview,
    zoomControl: !isPreview,
    zoomAnimation: animate,
    fadeAnimation: animate,
    trackResize: false,
  });
  map.attributionControl.setPrefix(false);
  L.tileLayer(TILES, { maxZoom: MAX_ZOOM, attribution: CREDIT }).addTo(map);

  const places = lines.map((line) => line.map(({ lat, lon }): L.LatLngTuple => [lat, lon]));
  const style = { interactive: false, smoothFactor: 0.5 };
  L.polyline(places, { className: 'track-outline', ...style }).addTo(map);
  const track = L.polyline(places, { className: 'track-line', ...style }).addTo(map);
  const dot = L.circleMarker([0, 0], { radius: 7, className: 'track-dot', interactive: false });

  const fit = () => {
    map.invalidateSize({ animate: false });
    map.fitBounds(track.getBounds(), { padding: [24, 24], animate: false });
  };
  fit();
  const resized = new ResizeObserver(fit);
  resized.observe(element);

  return {
    mark: (spot) => {
      if (spot) {
        dot.setLatLng([spot.lat, spot.lon]).addTo(map);
      } else {
        dot.remove();
      }
    },
    remove: () => {
      resized.disconnect();
      map.remove();
    },
  };
}
