import { fireEvent, render, screen } from '@testing-library/react';

import { MarkdownField, Targets } from '@/editor/PageLinks';

test('the picker writes the stable id and can repair an old link without changing its text', () => {
  const onChange = jest.fn();
  const field = { label: 'Story', placeholder: 'Write here', max: 500 };
  const editor = (value: string) => (
    <Targets.Provider value={[{ id: '42', title: 'Pack [list]', path: '/gear', published: true }]}>
      <MarkdownField field={field} value={value} onChange={onChange} />
    </Targets.Provider>
  );
  const { rerender } = render(editor('See my list.'));
  const area = screen.getByRole<HTMLTextAreaElement>('textbox');
  const insert = () => {
    fireEvent.change(screen.getByRole('combobox'), { target: { value: '42' } });
    fireEvent.click(screen.getByRole('button'));
  };
  area.setSelectionRange(4, 11);
  insert();
  expect(onChange).toHaveBeenLastCalledWith('See [my list](page:42).');
  rerender(editor('See [my list](page:99).'));
  area.setSelectionRange(7, 7);
  insert();
  expect(onChange).toHaveBeenLastCalledWith('See [my list](page:42).');
  rerender(editor(''));
  insert();
  expect(onChange).toHaveBeenLastCalledWith('[Pack \\[list\\]](page:42)');
});
