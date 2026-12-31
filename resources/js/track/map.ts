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

/** The map itself, kept around the given bounds when its size changes. */
function createMap(element: HTMLElement, isPreview: boolean, bounds: () => L.LatLngBounds, maxFitZoom?: number) {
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

  const fit = () => {
    map.invalidateSize({ animate: false });
    map.fitBounds(bounds(), { padding: [24, 24], maxZoom: maxFitZoom, animate: false });
  };
  const resized = new ResizeObserver(fit);

  return {
    map,
    start: () => {
      fit();
      resized.observe(element);
    },
    remove: () => {
      resized.disconnect();
      map.remove();
    },
  };
}

export function drawMap(element: HTMLElement, lines: Line[], isPreview: boolean): TrackMap {
  const places = lines.map((line) => line.map(({ lat, lon }): L.LatLngTuple => [lat, lon]));
  const style = { interactive: false, smoothFactor: 0.5 };
  const track = L.polyline(places, { className: 'track-line', ...style });
  const { map, start, remove } = createMap(element, isPreview, () => track.getBounds());
  L.polyline(places, { className: 'track-outline', ...style }).addTo(map);
  track.addTo(map);
  const dot = L.circleMarker([0, 0], { radius: 7, className: 'track-dot', interactive: false });
  start();

  return {
    mark: (spot) => {
      if (spot) {
        dot.setLatLng([spot.lat, spot.lon]).addTo(map);
      } else {
        dot.remove();
      }
    },
    remove,
  };
}

export interface Place {
  lat: number;
  lon: number;
  name: string;
  isDone: boolean;
  /** Shown when the pin is opened. Not needed when the page already says it all. */
  details: HTMLElement | undefined;
}

/** A town and its surroundings, so that one place alone still shows where it is. */
const PLACE_ZOOM = 12;

export function drawPlaces(element: HTMLElement, places: Place[], isPreview: boolean): () => void {
  const bounds = L.latLngBounds(places.map(({ lat, lon }): L.LatLngTuple => [lat, lon]));
  const { map, start, remove } = createMap(element, isPreview, () => bounds, PLACE_ZOOM);
  for (const { lat, lon, name, isDone, details } of places) {
    const pin = L.marker([lat, lon], {
      icon: L.divIcon({ className: isDone ? 'map-pin is-done' : 'map-pin', iconSize: [22, 22] }),
      title: name,
      alt: name,
      interactive: details !== undefined,
      keyboard: details !== undefined,
      // A done pin is never hidden under one that isn't.
      zIndexOffset: isDone ? 1000 : 0,
    }).addTo(map);
    if (details) {
      pin.bindPopup(details, { maxWidth: 240, autoPanPaddingTopLeft: [8, 56] });
      // From the keyboard, go straight to the links instead of past every other pin.
      pin.on('popupopen', () => {
        if (document.activeElement === pin.getElement()) details.querySelector('a')?.focus({ preventScroll: true });
      });
      details.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        pin.closePopup();
        pin.getElement()?.focus({ preventScroll: true });
      });
    }
  }
  start();
  return remove;
}
