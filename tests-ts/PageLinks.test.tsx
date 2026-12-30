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
  const select = (start: number, end: number) => {
    const box = screen.getByRole('textbox');
    // jsdom only focuses an editable element that has a tab stop.
    box.tabIndex = 0;
    box.focus();
    const text = box.querySelector('p')?.firstChild;
    if (text) window.getSelection()?.setBaseAndExtent(text, start, text, end);
    document.dispatchEvent(new Event('selectionchange'));
  };
  const insert = () => {
    fireEvent.change(screen.getByRole('combobox'), { target: { value: '42' } });
    fireEvent.click(screen.getByRole('button', { name: 'Insert or update link' }));
  };
  select(4, 11);
  insert();
  expect(onChange).toHaveBeenLastCalledWith('See [my list](page:42).');
  rerender(editor('See [my list](page:99).'));
  select(7, 7);
  insert();
  expect(onChange).toHaveBeenLastCalledWith('See [my list](page:42).');
  rerender(editor(''));
  insert();
  expect(onChange).toHaveBeenLastCalledWith('[Pack \\[list\\]](page:42)');
});
