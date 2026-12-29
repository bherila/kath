import type { Content } from '@puckeditor/core';

import { keepThirdColumn } from '@/editor/blocks';
import { toHtml } from '@/editor/toHtml';

const text = (id: string, value: string) => ({ type: 'Markdown', props: { id, text: value } });

function page(content: Content): HTMLElement {
  const element = document.createElement('div');
  element.innerHTML = toHtml(content);
  return element;
}

test('Markdown becomes HTML, with the title left as the only h1', () => {
  const html = toHtml([text('a', '# Big\n\nSome **bold** text\n\n- one')]);

  expect(html).toContain('<h2>Big</h2>');
  expect(html).toContain('<strong>bold</strong>');
  expect(html).toContain('<li>one</li>');
  expect(html).not.toContain('<h1');
});

test('raw HTML and script links in Markdown are not passed on', () => {
  const element = page([text('a', '<img src=x onerror=alert(1)>\n\n[link](javascript:alert(1))')]);

  expect(element.querySelector('img')).toBeNull();
  expect(element.querySelector('a')?.getAttribute('href')).toBe('');
});

test('blocks nest, and only the chosen number of columns is shown', () => {
  const columns = (layout: string) => ({
    type: 'Columns',
    props: { id: 'c', layout, first: [text('a', 'Left')], second: [text('b', 'Right')], third: [] },
  });
  const section = (layout: string) => [
    { type: 'Section', props: { id: 's', background: 'tinted', width: 'wide', content: [columns(layout)] } },
  ];

  const element = page(section('wide-left'));
  expect([...element.querySelectorAll('.block-section .is-wide-left .block-column')].map((column) => column.textContent)).toEqual(['Left', 'Right']);
  expect(page(section('three')).querySelectorAll('.block-column')).toHaveLength(3);
});

test('going from three columns to two keeps the third column’s blocks', () => {
  const block = { props: { id: 'c', layout: 'equal', first: [], second: [text('b', 'B')], third: [text('c', 'C')] } };

  expect(keepThirdColumn(block).props).toMatchObject({ second: [text('b', 'B'), text('c', 'C')], third: [] });
  const three = { props: { ...block.props, layout: 'three' } };
  expect(keepThirdColumn(three)).toBe(three);
});

test('trip facts show what is filled in, including zero', () => {
  const facts = (props: object) => page([{ type: 'TripFacts', props: { id: 't', route: '', distance: null, gain: null, time: '', ...props } }]);

  expect([...facts({ distance: 12.5, gain: 0 }).querySelectorAll('.block-fact')].map((fact) => fact.textContent)).toEqual(['Distance12.5 miles', 'Elevation gain0 ft']);
  expect(facts({}).querySelector('dl')).toBeNull();
});

test('hints for unfinished blocks are never published', () => {
  expect(page([text('a', '  ')]).textContent).toBe('');
});

test('internal Markdown links keep a stable marker in saved HTML, including inside slots', () => {
  const content = [text('a', '[Go](page:42) [Home](page:home) [Offsite](https://example.test) [Email](mailto:hi@example.test) [Here](#top) `[Example](page:99)`')];
  const element = page([{ type: 'Section', props: { id: 's', background: 'tinted', width: 'wide', content } }]);
  expect(element.querySelector('a[data-page="42"]')?.textContent).toBe('Go');
  expect(element.querySelectorAll('[data-page]')).toHaveLength(2);
  expect([...element.querySelectorAll('a[href]')].map((a) => a.getAttribute('href'))).toEqual(['https://example.test', 'mailto:hi@example.test', '#top']);
  expect(element.innerHTML).not.toContain('href="page:');
});

test('live lists persist only their block ID, even inside columns', () => {
  const first = ['LatestPosts', 'FeaturedTrips', 'CategoryPosts', 'RelatedPosts'].map((type, index) => ({
    type, props: { id: 'list-' + index, heading: 'Never store this', limit: '4', trips: ['13'], category: 'skiing' },
  }));
  const element = page([{ type: 'Columns', props: { id: 'wrap', layout: 'equal', first, second: [], third: [] } }]);
  expect([...element.querySelectorAll('[data-trip-list]')].map((item) => item.getAttribute('data-trip-list'))).toEqual(['list-0', 'list-1', 'list-2', 'list-3']);
  expect(element.textContent).toBe('');
});
