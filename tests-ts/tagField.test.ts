import { createTagField, type TagChoice, type TagField, type TagFieldOptions } from '@/editor/tagField';

const choices: TagChoice[] = [
  { id: 'title', label: 'Name', group: 'This trip', value: 'First snow' },
  { id: 'gain', label: 'Elevation gain', group: 'This trip', value: '' },
  { id: 'site.name', label: 'Site name', group: 'Site', value: 'Example' },
];
let field: TagField;
const onChange = jest.fn();

function open(value: string, more: Partial<TagFieldOptions> = {}): HTMLElement {
  document.body.innerHTML = '<span id="label">Text</span><div id="root"></div>';
  onChange.mockClear();
  field = createTagField({ root: document.querySelector<HTMLElement>('#root')!, id: 'f', choices, value, placeholder: 'Write', max: 100, isOneLine: false, labelledBy: 'label', onChange, ...more });
  return field.box;
}

const press = (key: string, more: KeyboardEventInit = {}) => field.box.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...more }));
const menu = () => document.querySelector('[role=listbox]');
const settle = () => new Promise((resolve) => { setTimeout(resolve, 0); });

beforeAll(() => {
  // jsdom has no layout.
  Element.prototype.scrollIntoView = jest.fn();
  const none = () => ({ top: 0, bottom: 0, left: 0, right: 0, width: 0, height: 0, x: 0, y: 0, toJSON: () => ({}) });
  Range.prototype.getBoundingClientRect = none;
  Range.prototype.getClientRects = () => [none()] as unknown as DOMRectList;
});
afterEach(() => field.destroy());

test('text with fields survives a round trip and other braces stay text', () => {
  const text = 'Up {title}, by {site.name}.\n\nNot {a tag} or {';
  const box = open(text);
  expect(field.getText()).toBe(text);
  expect([...box.querySelectorAll('.tag')].map((tag) => tag.textContent)).toEqual(['Name', 'Site name']);
  field.setText('{Elevation Gain} ft');
  expect(field.getText()).toBe('{gain} ft');
  expect(onChange).not.toHaveBeenCalled();
});

test('a field that is gone or belongs elsewhere is marked, not dropped', () => {
  const box = open('{f_01k0000000000000000000000a} x');
  expect(box.querySelector('.is-missing')?.textContent).toBe('Removed field');
  expect(box.getAttribute('aria-invalid')).toBe('true');
  expect(document.querySelector('.tag-error')?.textContent).toBe('Removed field can’t be used here. Remove it or choose another field.');
  expect(field.getText()).toBe('{f_01k0000000000000000000000a} x');
});

test('the menu opens from the button, filters, and is announced', async () => {
  const box = open('Up ');
  field.insert();
  await settle();
  expect(menu()?.querySelectorAll('[role=option]')).toHaveLength(3);
  expect(menu()?.querySelectorAll('[role=group]')).toHaveLength(2);
  expect(menu()?.textContent).toContain('Elevation gainEmpty');
  expect(box.getAttribute('aria-activedescendant')).toBe('f-menu-0');
  press('ArrowUp');
  expect(menu()?.querySelector(`#${box.getAttribute('aria-activedescendant')}`)?.textContent).toContain('Site name');
  press('Enter');
  await settle();
  expect(field.getText().trim()).toBe('Up {site.name}');
  expect(menu()).toBeNull();
  expect(box.hasAttribute('aria-controls')).toBe(false);
  expect(onChange).toHaveBeenLastCalledWith(field.getText());
});

test('Escape takes back the brace that the button added', async () => {
  open('Up');
  field.insert();
  await settle();
  press('Escape');
  await settle();
  expect(field.getText()).toBe('Up');
  expect(menu()).toBeNull();
});

test('one line stays one line, and text past the limit is refused with a reason', async () => {
  const box = open('One\ntwo', { isOneLine: true, max: 10 });
  expect(field.getText()).toBe('One two');
  expect(box.getAttribute('aria-multiline')).toBe('false');
  press('Enter');
  expect(field.getText()).toBe('One two');
  field.setText('One two three');
  await settle();
  expect(field.getText()).toBe('One two');
  expect(document.querySelector('.tag-error')?.textContent).toBe('Keep this under 10 characters.');
});

test('positions count in the saved text', () => {
  open('Up {title} now');
  field.select(10);
  expect(field.getSelection()).toEqual({ start: 10, end: 10 });
  field.select(14);
  expect(field.getSelection()).toEqual({ start: 14, end: 14 });
});

test('text from outside does not open the menu', async () => {
  open('');
  field.setText('Up {na');
  await settle();
  expect(menu()).toBeNull();
});
