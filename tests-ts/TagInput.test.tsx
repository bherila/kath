import { act, render, screen } from '@testing-library/react';

import type { TagField } from '@/editor/tagField';
import { TagContext, TagInput } from '@/editor/TagInput';

const choices = [{ id: 'title', label: 'Name', group: 'This trip', value: 'First snow' }];

test('a late value never undoes newer typing, and a change from outside is shown', () => {
  const onChange = jest.fn();
  const fieldRef = { current: null as TagField | null };
  const input = (value: string) => (
    <TagContext.Provider value={choices}>
      <TagInput label="Text" value={value} max={100} fieldRef={fieldRef} onChange={onChange} />
    </TagContext.Provider>
  );
  const { rerender, unmount } = render(input('{title}'));
  const box = screen.getByRole('textbox', { name: 'Text' });
  expect(box.textContent).toBe('Name');
  const type = (text: string) => act(() => {
    // What an editor reports for each key.
    box.dispatchEvent(Object.assign(new Event('paste', { bubbles: true, cancelable: true }), { clipboardData: { getData: (kind: string) => kind === 'text/plain' ? text : '', items: [], files: [] } }));
  });
  act(() => fieldRef.current?.select(7));
  type('a');
  type('b');
  expect(onChange.mock.calls).toEqual([['{title}a'], ['{title}ab']]);
  rerender(input('{title}a'));
  expect(fieldRef.current?.getText()).toBe('{title}ab');
  rerender(input('{title}ab'));
  rerender(input('{title}a'));
  expect(fieldRef.current?.getText()).toBe('{title}a');
  unmount();
  expect(fieldRef.current).toBeNull();
});
