import { fireEvent, render, screen } from '@testing-library/react';

import { CategoryField, FeaturedField, TripContext, tripRenderers } from '@/editor/TripLists';

const settings = {
  categories: { skiing: 'Skiing', hiking: 'Hiking' },
  related: ['skiing'],
  trips: [
    { id: '2', title: 'Lake', categories: ['hiking'], date: 'Mar 6, 2025' },
    { id: '1', title: 'Ridge', categories: ['skiing'], date: 'Feb 2, 2025' },
  ],
};

test('featured selections are unique, ordered, bounded and repairable', () => {
  const onChange = jest.fn();
  const editor = (value: string[]) => (
    <TripContext.Provider value={settings}>
      <FeaturedField field={{ label: 'Trips', max: 2 }} value={value} onChange={onChange} />
    </TripContext.Provider>
  );
  const { rerender } = render(editor(['1']));
  expect(screen.queryByRole('option', { name: /Ridge/ })).toBeNull();
  fireEvent.change(screen.getByRole('combobox'), { target: { value: '2' } });
  expect(onChange).toHaveBeenLastCalledWith(['1', '2']);
  rerender(editor(['1', '2']));
  expect(screen.queryByRole('combobox')).toBeNull();
  fireEvent.click(screen.getByRole('button', { name: 'Move Lake up' }));
  expect(onChange).toHaveBeenLastCalledWith(['2', '1']);
  rerender(editor(['1', '99']));
  fireEvent.click(screen.getByRole('button', { name: 'Remove Unavailable trip #99' }));
  expect(onChange).toHaveBeenLastCalledWith(['1']);
});

test('the canvas previews the chosen order, category, overlap and limit', () => {
  const props = { id: 'a', heading: 'Other outings', puck: { isEditing: true } };
  const onChange = jest.fn();
  const { LatestPosts, CategoryPosts, FeaturedTrips, RelatedPosts } = tripRenderers;
  render(
    <TripContext.Provider value={settings}>
      <CategoryField value="" onChange={onChange} />
      <LatestPosts {...props} limit="1" />
      <CategoryPosts {...props} category="skiing" />
      <RelatedPosts {...props} />
      <FeaturedTrips {...props} trips={['1', '2', '99']} />
    </TripContext.Provider>,
  );
  fireEvent.change(screen.getByRole('combobox'), { target: { value: 'skiing' } });
  expect(onChange).toHaveBeenCalledWith('skiing');
  expect(screen.getAllByRole('heading', { level: 3 }).map((h) => h.textContent)).toEqual(['Lake', 'Ridge', 'Ridge', 'Ridge', 'Lake']);
  expect(screen.getByText(/Remove unavailable trips/)).toBeTruthy();
});

test('standalone pages explain how to populate an empty list', () => {
  render(<tripRenderers.RelatedPosts id="a" heading="" puck={{ isEditing: true }} />);
  expect(screen.getByText(/use Posts by category/)).toBeTruthy();
});
