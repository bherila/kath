import { defaultProps, definitions } from '@/editor/fields';
import { toHtml } from '@/editor/toHtml';
import { expandTrack } from '@/track/expand';
import { drawProfile, ticks } from '@/track/profile';
import { type Line, spotAt } from '@/track/track';

const hidden = { key: 'h', distance: 8047, gain: 610, high: 4401 };
const track = { key: 'k', name: 'Run from home.gpx', hidden, whole: { key: 'w', distance: 16093, gain: 610, high: 4401 } };

function block(props: object): HTMLElement {
  const element = document.createElement('div');
  element.innerHTML = toHtml([{ type: 'Track', props: { id: 't', track, ends: 'hidden', height: 'medium', profile: 'shown', download: 'no', ...props } }]);
  return element;
}

test('a track says nothing about its hidden ends unless they are shown', () => {
  const html = block({ download: 'yes' }).innerHTML;

  expect(html).toContain('data-track="h"');
  expect(html).toContain('/tracks/h.gpx');
  expect(html).toContain('5 miles');
  expect(html).not.toMatch(/"w"|\/w\.|"k"|10 miles|Run from home/);

  const whole = block({ ends: 'shown' });
  expect(whole.querySelector('[data-track]')?.getAttribute('data-track')).toBe('w');
  expect(whole.textContent).toContain('10 miles');
  expect(whole.querySelector('.track-hint, a')).toBeNull();
});

test('old and new tracks stack the map above the elevation chart by default', () => {
  expect(defaultProps(definitions.Track).layout).toBe('stacked');
  expect(block({}).querySelector('.track-visuals.is-stacked > .track-map + .track-profile')).not.toBeNull();
});

test.each(['wide-left', 'equal', 'wide-right'])('the %s layout pairs just the map and chart', (layout) => {
  const html = block({ layout, download: 'yes' });
  const visuals = html.querySelector(`.track-visuals.is-${layout}`);
  expect(visuals?.querySelector('.track-map + .track-profile')).toBeTruthy();
  expect(visuals?.children).toHaveLength(2);
  expect(html.querySelector('.track-visuals + .track-facts + .track-hint + .track-download')).not.toBeNull();
});

test('track facts use independent units, respect hidden ends and can be turned off separately', () => {
  const facts = (props: object) => [...block(props).querySelectorAll('dd')].map((item) => item.textContent);
  expect(facts({ distanceUnit: 'km', elevationUnit: 'm' })).toEqual(['8 km', '610 m', '4,401 m']);
  expect(facts({ distanceUnit: 'km', showHigh: 'hidden' })).toEqual(['8 km', '2,001 ft']);
  expect(facts({ elevationUnit: 'm', showGain: 'hidden' })).toEqual(['5 miles', '4,401 m']);
  const bare = block({ showHigh: 'hidden', showGain: 'hidden', showDistance: 'hidden' });
  expect(bare.querySelector('dl')).toBeNull();
  expect(bare.querySelector('.track-profile')).not.toBeNull();
  expect(bare.querySelector('.track-hint')).not.toBeNull();
});

test('a track without elevations has no elevation chart', () => {
  const facts = (element: HTMLElement) => [...element.querySelectorAll('dt')].map((label) => label.textContent);

  expect(facts(block({}))).toEqual(['Distance', 'Elevation gain', 'Highest point']);
  const flat = block({ layout: 'wide-left', track: { ...track, hidden: { ...hidden, gain: null, high: null } } });
  expect(facts(flat)).toEqual(['Distance']);
  expect(flat.querySelector('.track-profile')).toBeNull();
  expect(flat.querySelector('.track-visuals.is-stacked')).not.toBeNull();
  const hiddenProfile = block({ profile: 'hidden', layout: 'equal' });
  expect(hiddenProfile.querySelector('.track-profile')).toBeNull();
  expect(hiddenProfile.querySelector('.track-visuals.is-stacked')).not.toBeNull();
});

test('a track with nothing to show publishes nothing, rather than its ends', () => {
  expect(block({ track: { ...track, hidden: null } }).querySelector('.block-track')).toBeNull();
  expect(block({ track: null }).textContent).toBe('');
});

const lines: Line[] = [
  [
    { lat: 39, lon: -106, elevation: 3000, at: 0 },
    { lat: 39.01, lon: -106, elevation: 3100, at: 1000 },
  ],
  [
    { lat: 39.05, lon: -106, elevation: 3200, at: 1000 },
    { lat: 39.06, lon: -106.01, elevation: 3000, at: 2000 },
  ],
];

test('places between points are worked out, and gaps are not crossed', () => {
  expect(spotAt(lines, 0)).toEqual(lines[0]?.[0]);
  expect(spotAt(lines, 500)).toEqual({ lat: expect.closeTo(39.005), lon: -106, elevation: 3050, at: 500 });
  expect(spotAt(lines, 1000)?.lat).toBe(39.01);
  expect(spotAt(lines, 1500)?.elevation).toBe(3100);
  expect(spotAt(lines, 9999)?.lat).toBe(39.06);
});

test('axis labels are round numbers inside the range', () => {
  expect(ticks(9843, 14433, 3)).toEqual([10000, 12000, 14000]);
  expect(ticks(0, 1.2, 6)).toEqual([0, 0.2, 0.4, 0.6, 0.8, 1, 1.2]);
});

test('a narrow chart leaves room for distance labels and aligns the last label inward', () => {
  const width = jest.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(208);
  try {
    const element = document.createElement('div');
    const stop = drawProfile(element, [[{ lat: 0, lon: 0, elevation: 100, at: 0 }, { lat: 1, lon: 1, elevation: 200, at: 16093.44 }]], () => {});
    const labels = [...element.querySelectorAll('.profile-label')].filter((label) => label.textContent?.endsWith(' mi'));
    expect(labels.map((label) => label.textContent)).toEqual(['5 mi', '10 mi']);
    expect(labels.at(-1)?.getAttribute('text-anchor')).toBe('end');
    stop();
  } finally {
    width.mockRestore();
  }
});

test('the elevation chart works from the keyboard', () => {
  const element = document.createElement('div');
  const seen: (number | undefined)[] = [];
  drawProfile(element, lines, (spot) => seen.push(spot?.at));
  const chart = element.querySelector<HTMLElement>('[role=slider]');

  const press = (key: string) => chart?.dispatchEvent(new KeyboardEvent('keydown', { key }));
  press('ArrowLeft');
  press('End');
  expect(chart?.getAttribute('aria-valuetext')).toBe('1.2 miles, 9,843 ft');
  press('ArrowLeft');
  chart?.dispatchEvent(new Event('blur'));

  expect(seen).toEqual([0, 2000, 1960, undefined]);
  expect(element.querySelector('.profile-readout')?.textContent).toBe('');
  expect(element.querySelectorAll('.profile-line')).toHaveLength(2);
});

test('expanding and closing restores the same linked map and chart and returns focus', () => {
  HTMLDialogElement.prototype.showModal = function () { this.open = true; };
  HTMLDialogElement.prototype.close = function () { this.dispatchEvent(new Event('close')); };
  const root = block({ layout: 'wide-right' });
  document.body.append(root);
  const map = root.querySelector<HTMLElement>('.track-map')!;
  const profile = root.querySelector<HTMLElement>('.track-profile')!;
  const parent = map.parentElement;
  const remove = expandTrack(map, profile);
  const button = map.querySelector('button')!;
  button.click();
  const dialog = document.querySelector('dialog')!;
  expect(dialog.contains(map)).toBe(true);
  expect(dialog.contains(profile)).toBe(true);
  dialog.close();
  expect(map.parentElement).toBe(parent);
  expect(map.nextElementSibling).toBe(profile);
  expect(document.activeElement).toBe(button);
  remove();
  root.remove();
});

test('the profile, keyboard and accessible readouts follow the chosen units', () => {
  const element = block({ distanceUnit: 'km', elevationUnit: 'm' }).querySelector<HTMLElement>('.track-profile')!;
  const stop = drawProfile(element, lines, () => {});
  const chart = element.querySelector('[role=slider]');
  chart?.dispatchEvent(new KeyboardEvent('keydown', { key: 'End' }));
  expect(chart?.getAttribute('aria-valuetext')).toBe('2 km, 3,000 m');
  expect(element.querySelector('.profile-readout')?.textContent).toBe('2 km, 3,000 m');
  expect(chart?.textContent).toContain('2 km');
  expect(chart?.textContent).toContain('3,000 m');
  expect(chart?.textContent).not.toMatch(/ mi| ft/);
  stop();
});
