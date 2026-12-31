import type { Field } from '@puckeditor/core';
import { fireEvent, render, screen } from '@testing-library/react';

import { FieldPicker, Places, Progress } from '@/editor/CollectionList';
import { buildFields, definitions, relevantFields } from '@/editor/fields';
import { SharedContext } from '@/editor/SharedPart';
import { toHtml } from '@/editor/toHtml';
import { drawPlaces, type Place } from '@/track/map';
import { showPlaces } from '@/track/showPlaces';

jest.mock('@/track/map', () => ({ drawPlaces: jest.fn(() => jest.fn()) }));

const settings = {
  template: '', components: [],
  collections: [
    { id: '9', title: 'Peaks', url: '/p', counted: true, fields: [{ id: 'range', label: 'Range', type: 'choice' }, { id: 'where', label: 'Summit', type: 'location' }] },
    { id: '10', title: 'Huts', url: '/h', counted: false, fields: [] },
  ],
};
const shown = (type: 'Track' | 'CollectionList', props: object) => Object.keys(relevantFields(definitions[type], buildFields(definitions[type]) as Record<string, Field>, { ...props }));

test('a map shows only the settings that matter, and an older block is a GPX track', () => {
  expect(shown('Track', { show: 'places' })).toEqual(['show', 'collection', 'place', 'height']);
  const older = shown('Track', {});
  expect(older).toEqual(shown('Track', { show: 'track' }));
  expect(older).toEqual(expect.arrayContaining(['track', 'ends', 'height', 'profile', 'download']));
  expect(older).not.toContain('collection');
  expect(shown('CollectionList', {})).toEqual(['heading', 'collection', 'view']);
  expect(shown('CollectionList', { view: 'table' })).toContain('group');
});

test('a map of places saves only its marker, and never the track chosen before', () => {
  const version = { key: 'h', distance: 1, gain: 1, high: 1 };
  const track = { key: 'k', name: 'a.gpx', hidden: version, whole: version };
  expect(toHtml([{ type: 'Track', props: { id: 'm', show: 'places', collection: '9', height: 'medium', track } }])).toContain('<div data-collection-list="m"></div>');
  const html = (props: object) => toHtml([{ type: 'Track', props: { id: 't', track, ends: 'hidden', height: 'medium', profile: 'shown', download: 'no', ...props } }]);
  expect(html({ show: 'track', collection: '', place: '' })).toBe(html({}));
});

test('previews send the current settings and explain what a collection needs', () => {
  const editing = { isEditing: true };
  render(
    <SharedContext.Provider value={settings}>
      <Places id="a" collection="9" place="where" height="small" puck={editing} />
      <Places id="b" collection="10" place="" height="small" puck={editing} />
      <Progress id="c" collection="10" heading="" puck={editing} />
    </SharedContext.Provider>,
  );
  expect(screen.getByTitle('Peaks preview').getAttribute('src')).toBe('/admin/collections/9/cards?type=Track&place=where&height=small');
  expect(screen.getByText(/Huts has no map location yet/)).toBeTruthy();
  expect(screen.getByText(/Add a field for Huts to Trips/)).toBeTruthy();
});

test('a field picker offers fields of the right type from the chosen collection', () => {
  const choose = jest.fn();
  render(
    <SharedContext.Provider value={settings}>
      <FieldPicker value="gone" collection="9" onChange={choose} field={{ label: 'Group by', empty: 'No groups', types: ['choice', 'text'] }} />
    </SharedContext.Provider>,
  );
  const select = screen.getByRole<HTMLSelectElement>('combobox', { name: 'Group by' });
  expect([...select.options].map((option) => option.text)).toEqual(['No groups', 'Range']);
  expect(select.value).toBe('');
  fireEvent.change(select, { target: { value: 'range' } });
  expect(choose).toHaveBeenCalledWith('range');
});

test('pins come from the list, which stays on the page', () => {
  const block = document.createElement('div');
  block.innerHTML = '<div class="track-map"></div><ul><li data-at="39.1,-106.4" data-done><strong>Elbert</strong> <a href="/blog/up">Up</a></li><li data-at="38,-105"><strong>Pikes</strong></li></ul>';
  showPlaces(block);
  const places = jest.mocked(drawPlaces).mock.calls[0]?.[1] as Place[];
  expect(places.map(({ lat, lon, name, isDone }) => [lat, lon, name, isDone])).toEqual([[39.1, -106.4, 'Elbert', true], [38, -105, 'Pikes', false]]);
  expect(places[0]?.details?.querySelector('a')?.getAttribute('href')).toBe('/blog/up');
  expect(block.querySelectorAll('li a')).toHaveLength(1);
});
