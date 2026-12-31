import { displayChoices } from '@/editor/presets';

test('gallery presets fill old defaults and leave photos and captions on their own block', () => {
  const saved = displayChoices('Gallery', { id: 'g', layout: 'three', photos: [{ caption: 'private' }] });
  expect(saved).toEqual({ layout: 'three', ratio: 'square', fit: 'cover' });
});

test('applying a track preset never replaces the route or changes privacy or downloads', () => {
  const props = { id: 't', track: { key: 'local' }, ends: 'hidden', download: 'no', height: 'small' };
  const settings = displayChoices('Track', { ...props, track: { key: 'other' }, height: 'large', ends: 'shown', download: 'yes', distanceUnit: 'km' });
  expect(settings).toEqual({
    height: 'large', profile: 'shown', layout: 'stacked', distanceUnit: 'km', elevationUnit: 'ft',
    showDistance: 'shown', showGain: 'shown', showHigh: 'shown',
  });
  expect({ ...props, ...settings }).toMatchObject({ ...props, height: 'large' });
  expect(() => displayChoices('Track', { height: 'obsolete' })).toThrow('changed');
});
