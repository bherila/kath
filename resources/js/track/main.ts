import 'leaflet/dist/leaflet.css';

import { showTrack } from './showTrack';

document.querySelectorAll<HTMLElement>('[data-track]').forEach((block) => showTrack(block));
