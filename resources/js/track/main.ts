import 'leaflet/dist/leaflet.css';

import { showPlaces } from './showPlaces';
import { showTrack } from './showTrack';

document.querySelectorAll<HTMLElement>('[data-track]').forEach((block) => showTrack(block));
document.querySelectorAll<HTMLElement>('[data-places]').forEach((block) => showPlaces(block));
