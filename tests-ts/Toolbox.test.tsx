import { definitions } from '@/editor/fields';
import { find, groups, placeFor, tools } from '@/editor/Toolbox';

test('every block is in the toolbox once', () => {
  expect(Object.values(groups).flat().sort()).toEqual(Object.keys(definitions).sort());
  expect(Object.keys(tools).sort()).toEqual(Object.keys(definitions).sort());
});

test('search matches short names, full names and groups', () => {
  expect(find(' gpx ')).toEqual([['Trips', ['Track']]]);
  expect(find('latest posts')).toEqual([['Trips', ['LatestPosts']]]);
  expect(find('layout')).toEqual([['Layout', groups.Layout]]);
  expect(find('nothing like this')).toEqual([]);
  expect(find('')).toHaveLength(4);
});

describe('where a clicked block goes', () => {
  const root = 'root:default-zone';
  const types: Record<string, string> = { 'Section-1': 'Section', 'Columns-1': 'Columns' };
  const places: Record<string, { index: number; zone: string }> = {
    'Section-1': { index: 1, zone: root },
    'Columns-1': { index: 0, zone: 'Section-1:content' },
  };
  const page = (selected: { index: number; zone?: string } | null) => ({
    content: [{ type: 'Markdown', props: { id: 'a' } }, { type: 'Section', props: { id: 'Section-1' } }, { type: 'File', props: { id: 'b' } }],
    selected,
    getItemById: (id: string) => (types[id] ? { type: types[id] } : undefined),
    getSelectorForId: (id: string) => places[id],
  });

  test('at the end when nothing is selected, or below the selected block', () => {
    expect(placeFor('Gallery', page(null))).toEqual({ index: 3, zone: root });
    expect(placeFor('Gallery', page({ index: 0 }))).toEqual({ index: 1, zone: root });
    expect(placeFor('Gallery', page({ index: 2, zone: 'Columns-1:first' }))).toEqual({ index: 3, zone: 'Columns-1:first' });
  });

  test('outside a block that can’t hold it', () => {
    expect(placeFor('Columns', page({ index: 2, zone: 'Columns-1:first' }))).toEqual({ index: 1, zone: 'Section-1:content' });
    expect(placeFor('Section', page({ index: 2, zone: 'Columns-1:first' }))).toEqual({ index: 2, zone: root });
  });
});
