import { signStyles } from '@/editor/signStyles';

test('style tags, and copies of them, carry the nonce', () => {
  const target = document.implementation.createHTMLDocument();
  signStyles(target, 'abc');
  signStyles(target, 'abc');

  const style = target.createElement('style');
  expect(style.nonce).toBe('abc');
  expect((style.cloneNode(true) as HTMLStyleElement).nonce).toBe('abc');
  expect(target.createElement('div').nonce).toBeFalsy();
});
