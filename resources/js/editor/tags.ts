import './tags.css';

import { createTagField, type TagChoice } from './tagField';

/*
 * Turns <textarea data-tags="set"> and <input data-tags="set"> into tag fields. The
 * original stays in the form and keeps the saved text, so the page's own scripts can
 * go on reading it and listening to it.
 */

type Source = HTMLInputElement | HTMLTextAreaElement;

let count = 0;

function choicesFor(set: string): TagChoice[] {
  return JSON.parse(document.querySelector(`script[data-tag-set="${set}"]`)?.textContent ?? '[]') as TagChoice[];
}

function enhance(source: Source): void {
  const id = source.id || `tag-field-${++count}`;
  const label = source.labels?.[0];
  const root = document.createElement('div');
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'tag-insert';
  button.textContent = 'Insert field';
  button.setAttribute('aria-haspopup', 'listbox');
  const row = document.createElement('div');
  row.className = 'tag-row';
  if (label) {
    label.id ||= `${id}-label`;
    label.replaceWith(row);
    row.append(label);
    label.addEventListener('click', () => field.box.focus());
  } else {
    root.append(row);
  }
  row.append(button);
  source.before(root);

  const isOneLine = source instanceof HTMLInputElement;
  const lines = isOneLine ? 1 : source.rows;
  const field = createTagField({
    root,
    id,
    choices: choicesFor(source.dataset.tags ?? ''),
    value: source.value,
    placeholder: source.placeholder,
    max: source.maxLength > 0 ? source.maxLength : Number.MAX_SAFE_INTEGER,
    isOneLine,
    ...(label ? { labelledBy: label.id } : { name: source.getAttribute('aria-label') ?? 'Text' }),
    ...(source.hasAttribute('aria-describedby') ? { describedBy: source.getAttribute('aria-describedby') ?? '' } : {}),
    isInvalid: source.getAttribute('aria-invalid') === 'true',
    className: source.classList.contains('font-mono') ? 'font-mono text-sm' : '',
    onChange: (text) => {
      source.value = text;
      source.dispatchEvent(new Event('input', { bubbles: true }));
    },
  });
  field.box.style.minHeight = `calc(${lines * 1.7}em + 1.125rem)`;
  field.box.spellcheck = source.spellcheck;
  button.setAttribute('aria-label', `Insert field in ${label?.textContent?.trim() ?? 'text'}`);
  button.addEventListener('click', field.insert);

  // A browser can't focus a hidden control to say it is required. The server checks again.
  if (source.required) {
    source.required = false;
    field.box.setAttribute('aria-required', 'true');
  }
  source.hidden = true;
  source.focus = () => field.box.focus();
  source.addEventListener('input', () => field.setText(source.value));
  new MutationObserver(() => field.setPlaceholder(source.placeholder)).observe(source, { attributeFilter: ['placeholder'] });
  source.dataset.tagsReady = '';
}

function scan(): void {
  for (const source of document.querySelectorAll<Source>('[data-tags]:not([data-tags-ready])')) {
    enhance(source);
  }
}

scan();
// Sent by a page that adds a row to its form.
document.addEventListener('tags:added', scan);
