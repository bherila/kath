import { fireEvent, render, screen } from '@testing-library/react';

import { SharedContext, SharedField, SharedPart } from '@/editor/SharedPart';
import { toHtml } from '@/editor/toHtml';

test('shared sections link to the original and serialize only a placeholder', () => {
  const component = { id: '5', name: 'Banner', summary: 'Weekend', edit: '/admin/components/5' };
  const onChange = jest.fn();
  render(
    <SharedContext.Provider value={{ template: '/design', components: [component] }}>
      <SharedField value="5" onChange={onChange} />
      <SharedPart id="spot" component="5" puck={{ isEditing: true }} />
    </SharedContext.Provider>,
  );
  expect(screen.getByRole('link').getAttribute('href')).toBe(component.edit);
  expect(screen.getByText(component.summary)).toBeTruthy();
  fireEvent.change(screen.getByRole('combobox'), { target: { value: '' } });
  expect(onChange).toHaveBeenCalledWith('');
  const html = toHtml([{ type: 'SharedPart', props: { id: 'spot', component: '5' } }]);
  expect(html).toContain('<div data-shared-part="spot"></div>');
  expect(html).not.toContain('Weekend');
});
