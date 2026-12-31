import { previewWidth } from '@/editor/EditorBar';

test.each([
  [390, 390],
  [610, 390], // No width controls, even though the tablet width is closer.
  [637, 390],
  [638, 768],
  [820, 768],
  [1280, 1056],
])('chooses an editable preview for a %ipx screen', (screen, expected) => {
  expect(previewWidth(screen)).toBe(expected);
});
