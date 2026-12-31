import { enableGallery } from '@/gallery';

const gallery = () => {
  const list = document.createElement('ul');
  list.innerHTML = ['A', 'B', 'C', 'D'].map((name, index) => `
    <li><figure><a href="/media/${String(index).repeat(20)}/2000.webp"><img alt="${name}"></a><figcaption>${name} caption</figcaption></figure></li>
  `).join('');
  document.body.append(list);
  enableGallery(list);
  return [...list.querySelectorAll('a')];
};

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () { this.open = true; };
  HTMLDialogElement.prototype.close = function () { this.dispatchEvent(new Event('close')); };
});

afterEach(() => {
  document.body.replaceChildren();
  jest.restoreAllMocks();
});

test('open only the chosen gallery, preload neighbors, navigate with the keyboard and restore focus', () => {
  const links = gallery();
  gallery();
  const requested = jest.spyOn(HTMLImageElement.prototype, 'src', 'set');
  expect(requested).not.toHaveBeenCalled();
  links[1]?.click();
  const modal = document.querySelector('dialog');
  expect(requested.mock.calls.map(([url]) => url)).toEqual([links[1]?.href, links[0]?.href, links[2]?.href]);
  expect(modal?.textContent).toContain('B caption');
  expect(modal?.textContent).toContain('2 / 4');
  modal?.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }));
  expect(requested).toHaveBeenCalledTimes(4);
  expect(modal?.querySelector('img')?.alt).toBe('C');
  modal?.querySelector('button')?.click();
  expect(modal?.textContent).toContain('B caption');
  modal?.close();
  expect(document.querySelector('dialog')).toBeNull();
  expect(document.activeElement).toBe(links[1]);
});

test('horizontal swipes move one photo and ignore browser edges, vertical movement and pinching', () => {
  gallery()[0]?.click();
  const stage = document.querySelector('.viewer-photo');
  const swipe = (x: number, y: number, fingers = 1) => {
    stage?.dispatchEvent(new TouchEvent('touchstart', { touches: Array(fingers).fill({ clientX: x, clientY: 10 }) }));
    stage?.dispatchEvent(new TouchEvent('touchend', { changedTouches: [{ clientX: 30, clientY: y } as Touch] }));
  };
  swipe(200, 10);
  expect(stage?.querySelector('img')?.alt).toBe('B');
  swipe(window.innerWidth - 4, 10);
  swipe(200, 500);
  swipe(200, 10, 2);
  expect(stage?.querySelector('img')?.alt).toBe('B');
});
