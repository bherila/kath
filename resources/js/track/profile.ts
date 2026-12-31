import { type Line, type Spot, spotAt, trackUnits } from './track';

const HEIGHT = 180;
const MARGIN = { top: 10, right: 12, bottom: 24, left: 60 };

/** Draws elevation against distance, and reports the place being pointed at. */
export function drawProfile(element: HTMLElement, lines: Line[], onPoint: (spot: Spot | undefined) => void): () => void {
  // Older saved blocks have no unit classes.
  const units = trackUnits(element.classList.contains('distance-km') ? 'km' : 'mi', element.classList.contains('elevation-m') ? 'm' : 'ft');
  const length = lines.at(-1)?.at(-1)?.at ?? 0;
  const { ownerDocument: page } = element;

  const heading = page.createElement('p');
  heading.className = 'profile-heading';
  const title = page.createElement('span');
  title.textContent = 'Elevation';
  const readout = page.createElement('span');
  readout.className = 'profile-readout';
  heading.append(title, readout);

  const chart = page.createElement('div');
  chart.className = 'profile-chart';
  chart.tabIndex = 0;
  chart.setAttribute('role', 'slider');
  chart.setAttribute('aria-label', 'Place along the track');
  chart.setAttribute('aria-valuemin', '0');
  chart.setAttribute('aria-valuemax', '100');
  chart.setAttribute('aria-valuenow', '0');
  chart.setAttribute('aria-valuetext', units.formatDistance(0));
  element.replaceChildren(heading, chart);

  let at = 0;
  let plot = drawPlot(chart, lines, length, units);

  const point = (to: number) => {
    at = Math.min(length, Math.max(0, to));
    const spot = spotAt(lines, at);
    if (!spot || spot.elevation === null) {
      return;
    }
    plot.mark(spot);
    onPoint(spot);
    const text = `${units.formatDistance(at)}, ${units.formatElevation(spot.elevation)}`;
    readout.textContent = text;
    chart.setAttribute('aria-valuenow', String(Math.round((at / length) * 100)));
    chart.setAttribute('aria-valuetext', text);
  };
  const clear = () => {
    plot.mark(undefined);
    onPoint(undefined);
    readout.textContent = '';
  };

  const follow = (event: PointerEvent) => point(plot.distanceAt(event.clientX - chart.getBoundingClientRect().left));
  chart.addEventListener('pointerdown', follow);
  chart.addEventListener('pointermove', follow);
  chart.addEventListener('pointerleave', clear);
  chart.addEventListener('blur', clear);
  chart.addEventListener('keydown', (event) => {
    const step = length / 50;
    const target = { ArrowRight: at + step, ArrowUp: at + step, ArrowLeft: at - step, ArrowDown: at - step, Home: 0, End: length }[event.key];
    if (target !== undefined) {
      event.preventDefault();
      point(target);
    }
  });

  const resized = new ResizeObserver(() => {
    if (chart.clientWidth !== plot.width) {
      clear();
      plot = drawPlot(chart, lines, length, units);
    }
  });
  resized.observe(chart);
  return () => resized.disconnect();
}

interface Plot {
  width: number;
  distanceAt: (x: number) => number;
  mark: (spot: Spot | undefined) => void;
}

function drawPlot(chart: HTMLElement, lines: Line[], length: number, units: ReturnType<typeof trackUnits>): Plot {
  const width = chart.clientWidth;
  const left = MARGIN.left;
  const right = Math.max(left + 1, width - MARGIN.right);
  const bottom = HEIGHT - MARGIN.bottom;

  const elevations = lines.flat().map(({ elevation }) => units.elevation(elevation ?? 0));
  const lowest = elevations.reduce((low, value) => Math.min(low, value), Infinity);
  const highest = Math.max(lowest + units.minimumRange, elevations.reduce((high, value) => Math.max(high, value), -Infinity));
  const heightTicks = ticks(lowest, highest, 4);

  const x = (at: number) => left + (at / length) * (right - left);
  const y = (value: number) => bottom - ((value - lowest) / (highest - lowest)) * (bottom - MARGIN.top);
  const place = ({ at, elevation }: Spot) => `${x(at).toFixed(1)},${y(units.elevation(elevation ?? 0)).toFixed(1)}`;

  const draw = (name: string, attributes: Record<string, string | number>, text = '') => {
    const shape = chart.ownerDocument.createElementNS('http://www.w3.org/2000/svg', name);
    Object.entries(attributes).forEach(([attribute, value]) => shape.setAttribute(attribute, String(value)));
    shape.textContent = text;
    return shape;
  };

  const svg = draw('svg', { width, height: HEIGHT, 'aria-hidden': 'true' });
  for (const value of heightTicks) {
    svg.append(
      draw('line', { class: 'profile-grid', x1: left, x2: right, y1: y(value), y2: y(value) }),
      draw('text', { class: 'profile-label', x: left - 8, y: y(value) + 4, 'text-anchor': 'end' }, `${value.toLocaleString('en-US')} ${units.elevationUnit}`),
    );
  }
  const distance = units.distance(length);
  // On narrow profiles, leave room for the units and keep the last label inside the SVG.
  const intervals = Math.max(2, Math.min(6, Math.floor((right - left) / 64)));
  for (const value of ticks(0, distance, intervals)) {
    const position = x((value / distance) * length);
    const anchor = position > width - 32 ? 'end' : 'middle';
    svg.append(draw('text', { class: 'profile-label', x: position, y: HEIGHT - 6, 'text-anchor': anchor }, value === 0 ? '0' : `${value.toLocaleString('en-US')} ${units.distanceUnit}`));
  }
  for (const line of lines) {
    const path = line.map(place).join('L');
    const from = x(line[0]?.at ?? 0).toFixed(1);
    const to = x(line.at(-1)?.at ?? 0).toFixed(1);
    svg.append(draw('path', { class: 'profile-fill', d: `M${from},${bottom}L${path}L${to},${bottom}Z` }), draw('path', { class: 'profile-line', d: `M${path}` }));
  }
  const cursor = draw('line', { class: 'profile-cursor', y1: MARGIN.top, y2: bottom });
  const dot = draw('circle', { class: 'track-dot', r: 5 });
  chart.replaceChildren(svg);

  return {
    width,
    distanceAt: (position) => ((position - left) / (right - left)) * length,
    mark: (spot) => {
      if (!spot || spot.elevation === null) {
        cursor.remove();
        dot.remove();
        return;
      }
      cursor.setAttribute('x1', String(x(spot.at)));
      cursor.setAttribute('x2', String(x(spot.at)));
      dot.setAttribute('cx', String(x(spot.at)));
      dot.setAttribute('cy', String(y(units.elevation(spot.elevation))));
      svg.append(cursor, dot);
    },
  };
}

/** Round numbers from one value to another, about as many as asked for. */
export function ticks(from: number, to: number, count: number): number[] {
  const rough = (to - from) / count;
  const power = 10 ** Math.floor(Math.log10(rough));
  const step = power * ([1, 2, 5].find((size) => size * power >= rough) ?? 10);
  const first = Math.ceil(from / step);
  const last = Math.floor(to / step + 1e-9);
  return Array.from({ length: Math.max(0, last - first + 1) }, (_empty, index) => Number(((first + index) * step).toPrecision(12)));
}
