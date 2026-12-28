import '@testing-library/jest-dom';

// @ts-expect-error The project has no Node types; only the tests run in Node.
import { TextDecoder, TextEncoder } from 'node:util';

// Puck and React's HTML renderer expect these when they load. jsdom has neither.
Object.assign(globalThis, {
  TextDecoder,
  TextEncoder,
  ResizeObserver: class {
    observe() {}
    unobserve() {}
    disconnect() {}
  },
});
