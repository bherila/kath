import { fireEvent, render, screen } from '@testing-library/react';

import { CollectionField, CollectionList } from '@/editor/CollectionList';
import { SharedContext } from '@/editor/SharedPart';

test('choose a collection by ID and persist only the block marker', () => {
  const settings = { template: '', components: [], collections: [{ id: '9', title: 'Peaks', url: '/admin/collections/9/items' }] };
  const choose = jest.fn();
  const list = (isEditing: boolean) => (
    <SharedContext.Provider value={settings}>
      <CollectionList collection="9" heading="Summits" id="hills" puck={{ isEditing }} />
    </SharedContext.Provider>
  );
  const { rerender, container } = render(
    <SharedContext.Provider value={settings}>
      <CollectionField value="" onChange={choose} />
    </SharedContext.Provider>,
  );
  fireEvent.change(screen.getByRole('combobox'), { target: { value: '9' } });
  expect(choose).toHaveBeenCalledWith('9');
  rerender(list(true));
  expect(screen.getByTitle('Peaks preview').getAttribute('src')).toEqual('/admin/collections/9/cards');
  rerender(list(false));
  expect(container.innerHTML).toBe('<div data-collection-list="hills"></div>');
});
