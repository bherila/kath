import { Editor, Extension, type JSONContent, type Range } from '@tiptap/core';
import { Document } from '@tiptap/extension-document';
import { Mention } from '@tiptap/extension-mention';
import { Paragraph } from '@tiptap/extension-paragraph';
import { Text } from '@tiptap/extension-text';
import { history, redo, undo } from '@tiptap/pm/history';
import { Fragment, type Node, Slice } from '@tiptap/pm/model';
import { Plugin } from '@tiptap/pm/state';
import type { SuggestionProps } from '@tiptap/suggestion';

/** One entry in the menu. App\View\Tags builds these. */
export interface TagChoice {
  id: string;
  label: string;
  group: string;
  value: string;
}

export interface TagFieldOptions {
  /** Holds the box, its message and, when `label` is given, a row above with the label. */
  root: HTMLElement;
  /** Unique on the page. */
  id: string;
  choices: TagChoice[];
  value: string;
  placeholder: string;
  max: number;
  isOneLine: boolean;
  /** How the field is announced: the ID of its visible label, or a name. */
  labelledBy?: string;
  name?: string;
  describedBy?: string;
  isInvalid?: boolean;
  className?: string;
  onChange: (text: string) => void;
}

export interface TagField {
  box: HTMLElement;
  getText: () => string;
  /** Replaces everything without reporting a change. */
  setText: (text: string) => void;
  setPlaceholder: (text: string) => void;
  /** Positions in the saved text, where a tag is as long as its ID in braces. */
  getSelection: () => { start: number; end: number };
  select: (offset: number) => void;
  /** Adds the opening brace, which opens the menu. */
  insert: () => void;
  destroy: () => void;
}

const FIELD = /(\{[^{}]+\})/;

function tagged(node: Node): { id: string; label: string } {
  return node.attrs as { id: string; label: string };
}

/** The saved form: a tag is its ID in braces and a line is a paragraph. */
function serialize(node: Node): string {
  return node.textBetween(0, node.content.size, '\n', (leaf) => `{${tagged(leaf).id}}`);
}

/** Names typed or pasted by hand work too. */
function find(name: string, choices: TagChoice[]): TagChoice | undefined {
  const text = name.trim();
  return choices.find(({ id }) => id === text) ?? choices.find(({ label }) => label.toLowerCase() === text.toLowerCase());
}

function parseLine(line: string, choices: TagChoice[]): JSONContent {
  const content = line.split(FIELD).filter(Boolean).map((part): JSONContent => {
    const name = FIELD.test(part) ? part.slice(1, -1) : '';
    const choice = name && find(name, choices);
    if (choice) {
      return { type: 'mention', attrs: { id: choice.id, label: choice.label } };
    }
    // The site made this ID, so it is a field that was removed and not the writer's own braces.
    return /^(?:f_[0-9a-z]{26}|site\.\w+|page\.\w+)$/i.test(name)
      ? { type: 'mention', attrs: { id: name, label: 'Removed field' } }
      : { type: 'text', text: part };
  });
  return { type: 'paragraph', content };
}

function parse(text: string, choices: TagChoice[], isOneLine: boolean): JSONContent[] {
  const lines = isOneLine ? [text.replaceAll(/\s*\n\s*/g, ' ')] : text.replaceAll(/\r\n?/g, '\n').split('\n');
  return lines.map((line) => parseLine(line, choices));
}

export function createTagField(options: TagFieldOptions): TagField {
  const { root, id, choices, max, isOneLine } = options;
  const mount = document.createElement('div');
  const error = document.createElement('p');
  error.className = 'tag-error';
  error.id = `${id}-tag-error`;
  error.setAttribute('role', 'status');
  const live = document.createElement('p');
  live.className = 'sr-only';
  live.setAttribute('aria-live', 'polite');
  root.append(mount, error, live);

  const menu = createMenu(`${id}-menu`, live);
  const has = (tag: string) => choices.some((choice) => choice.id === tag);
  let isTouched = false;
  let isFull = false;
  let isSilent = false;
  // Text that arrives from outside must not open the menu. Puck keeps a hidden copy of each field.
  let isWriting = false;

  const Tag = Mention.extend({
    // A tag pasted from another box may not exist here. Show that instead of losing it.
    renderHTML({ node }) {
      const tag = tagged(node);
      return ['span', { class: has(tag.id) ? 'tag' : 'tag is-missing', 'data-type': 'mention', 'data-id': tag.id, 'data-label': tag.label }, tag.label];
    },
  });

  const History = Extension.create({
    name: 'history',
    addProseMirrorPlugins: () => [history()],
    addKeyboardShortcuts: () => {
      const run = (step: typeof undo) => ({ editor: { state, view } }: { editor: Editor }) => {
        step(state, view.dispatch);
        return true;
      };
      return { 'Mod-z': run(undo), 'Shift-Mod-z': run(redo), 'Mod-y': run(redo) };
    },
  });

  const Limit = Extension.create({
    name: 'limit',
    addProseMirrorPlugins: () => [
      new Plugin({
        filterTransaction: (change, state) => {
          const next = change.docChanged ? serialize(change.doc).length : 0;
          const isRefused = next > max && next > serialize(state.doc).length;
          if (change.docChanged && isFull !== isRefused) {
            isFull = isRefused;
            queueMicrotask(check);
          }
          return !isRefused;
        },
      }),
    ],
  });

  const editor = new Editor({
    element: mount,
    injectCSS: false,
    extensions: [
      isOneLine ? Document.extend({ content: 'paragraph' }) : Document,
      Paragraph,
      Text,
      History,
      Limit,
      Tag.configure({
        deleteTriggerWithBackspace: true,
        renderText: ({ node }) => `{${tagged(node).label}}`,
        suggestion: {
          char: '{',
          allowSpaces: true,
          allowedPrefixes: null,
          decorationClass: 'tag-typing',
          allow: () => isWriting,
          items: ({ query }) => {
            const text = query.trim().toLowerCase();
            return choices.filter(({ label }) => label.toLowerCase().includes(text));
          },
          command: ({ editor: target, range, props }) => {
            const { id: tag, label } = props as TagChoice;
            target.chain().focus().insertContentAt(range as Range, { type: 'mention', attrs: { id: tag, label } }).run();
            live.textContent = `${label} added.`;
          },
          render: () => menu.handlers(() => editor),
        },
      }),
    ],
    content: { type: 'doc', content: parse(options.value, choices, isOneLine) },
    editorProps: {
      attributes: {
        id: `${id}-box`,
        class: `tag-box ${options.className ?? ''}`,
        role: 'textbox',
        'aria-multiline': String(!isOneLine),
        'aria-autocomplete': 'list',
        'aria-describedby': [options.describedBy, error.id].filter(Boolean).join(' '),
        ...(options.labelledBy ? { 'aria-labelledby': options.labelledBy } : { 'aria-label': options.name ?? '' }),
        spellcheck: 'true',
      },
      handleKeyDown: (_view, event) => isOneLine && event.key === 'Enter',
      // {Elevation} pasted from an email or a document becomes a tag again.
      clipboardTextParser: (text, _context, _plain, view) => {
        const nodes = parse(text, choices, isOneLine).map((line) => view.state.schema.nodeFromJSON(line));
        return new Slice(Fragment.from(nodes), 1, 1);
      },
    },
    onUpdate: () => {
      check();
      if (!isSilent) {
        options.onChange(serialize(editor.state.doc));
      }
    },
    onFocus: () => {
      isTouched = true;
      isWriting = true;
    },
  });
  const box = editor.view.dom;
  // The page around the box has its own undo.
  box.addEventListener('keydown', (event) => {
    isWriting = true;
    if ((event.metaKey || event.ctrlKey) && ['z', 'y'].includes(event.key.toLowerCase())) {
      event.stopPropagation();
    }
  });

  function check(): void {
    const missing: string[] = [];
    editor.state.doc.descendants((node) => {
      if (node.type.name === 'mention' && !has(tagged(node).id)) {
        missing.push(tagged(node).label);
      }
    });
    let message = '';
    if (missing.length > 0) {
      message = `${[...new Set(missing)].join(', ')} can’t be used here. Remove it or choose another field.`;
    } else if (isFull) {
      message = `Keep this under ${max.toLocaleString('en-US')} characters.`;
    }
    if (error.textContent !== message) {
      error.textContent = message;
    }
    editor.view.dom.setAttribute('aria-invalid', String(message !== '' || options.isInvalid === true));
    editor.view.dom.classList.toggle('is-empty', editor.state.doc.childCount === 1 && editor.state.doc.firstChild?.content.size === 0);
  }

  function setPlaceholder(text: string): void {
    box.dataset.placeholder = text;
    box.setAttribute('aria-placeholder', text);
  }
  setPlaceholder(options.placeholder);
  check();

  const offsetOf = (position: number) => serialize(editor.state.doc.cut(0, position)).length;

  return {
    box,
    getText: () => serialize(editor.state.doc),
    setText: (text) => {
      if (text !== serialize(editor.state.doc)) {
        isSilent = true;
        isWriting = false;
        editor.commands.setContent({ type: 'doc', content: parse(text, choices, isOneLine) });
        isSilent = false;
      }
    },
    setPlaceholder,
    getSelection: () => {
      const { from, to } = editor.state.selection;
      return { start: offsetOf(from), end: offsetOf(to) };
    },
    select: (offset) => {
      let position = 1;
      while (position < editor.state.doc.content.size - 1 && offsetOf(position) < offset) {
        position += 1;
      }
      editor.chain().focus().setTextSelection(position).run();
    },
    insert: () => {
      isWriting = true;
      editor.chain().focus(isTouched ? null : 'end').insertContent('{').run();
      menu.removesBrace();
    },
    destroy: () => {
      editor.destroy();
      menu.close();
      root.replaceChildren();
    },
  };
}

type Suggestions = SuggestionProps<TagChoice, TagChoice>;

/** A list the text box points to, so focus and the caret stay in the text. */
function createMenu(id: string, live: HTMLElement) {
  let element: HTMLElement | null = null;
  let props: Suggestions | null = null;
  let active = 0;
  let isFromButton = false;

  function close(): void {
    element?.remove();
    element = null;
    isFromButton = false;
    const box = props?.editor.isDestroyed === false ? props.editor.view.dom : null;
    box?.removeAttribute('aria-controls');
    box?.removeAttribute('aria-activedescendant');
  }

  function choose(index: number): void {
    const item = props?.items[index];
    if (item) {
      props?.command(item);
    }
  }

  function open(): HTMLElement {
    const list = document.createElement('div');
    list.className = 'tag-menu';
    list.id = id;
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', 'Fields');
    list.addEventListener('pointerdown', (event) => event.preventDefault()); // Keep the text box focused.
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
      const option = (event.target as HTMLElement).closest<HTMLElement>('[role=option]');
      if (option) {
        choose(Number(option.dataset.index));
      }
    });
    document.body.append(list);
    return list;
  }

  function draw(): void {
    if (!props || props.items.length === 0) {
      close();
      return;
    }
    element ??= open();
    const groups = new Map<string, HTMLElement>();
    for (const [index, { group, label, value }] of props.items.entries()) {
      let section = groups.get(group);
      if (!section) {
        section = document.createElement('div');
        section.setAttribute('role', 'group');
        section.setAttribute('aria-label', group);
        const heading = document.createElement('b');
        heading.textContent = group;
        heading.setAttribute('aria-hidden', 'true');
        section.append(heading);
        groups.set(group, section);
      }
      const option = document.createElement('div');
      option.className = 'tag-option';
      option.id = `${id}-${index}`;
      option.dataset.index = String(index);
      option.setAttribute('role', 'option');
      option.setAttribute('aria-selected', String(index === active));
      const name = document.createElement('span');
      name.textContent = label;
      const now = document.createElement('span');
      now.textContent = value || 'Empty';
      option.append(name, now);
      section.append(option);
    }
    element.replaceChildren(...groups.values());
    const box = props.editor.view.dom;
    box.setAttribute('aria-controls', id);
    box.setAttribute('aria-activedescendant', `${id}-${active}`);
    place(element, props.clientRect?.() ?? null);
    element.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' });
    live.textContent = `${props.items[active]?.label ?? ''}, ${active + 1} of ${props.items.length}`;
  }

  function start(next: Suggestions): void {
    props = next;
    active = 0;
    draw();
  }

  return {
    close,
    /** Escape then also takes back the brace that the button added. */
    removesBrace: () => {
      isFromButton = true;
    },
    handlers: (editor: () => Editor) => ({
      onStart: start,
      onUpdate: start,
      onExit: close,
      onKeyDown: ({ event, range }: { event: KeyboardEvent; range: Range }) => {
        if (!element || !props) {
          return false;
        }
        const count = props.items.length;
        switch (event.key) {
          case 'ArrowDown':
            active = (active + 1) % count;
            break;
          case 'ArrowUp':
            active = (active + count - 1) % count;
            break;
          case 'Enter':
          case 'Tab':
            choose(active);
            return true;
          case 'Escape':
            // Puck and dialogs also listen for Escape.
            event.stopPropagation();
            if (!isFromButton) {
              return false;
            }
            editor().commands.deleteRange(range);
            return true;
          default:
            return false;
        }
        draw();
        return true;
      },
    }),
  };
}

function place(menu: HTMLElement, caret: DOMRect | null): void {
  if (!caret) {
    return;
  }
  const { offsetWidth: width, offsetHeight: height } = menu;
  const bottom = window.visualViewport ? window.visualViewport.offsetTop + window.visualViewport.height : window.innerHeight;
  const isBelow = caret.bottom + 6 + height <= bottom || caret.top < height + 6;
  const left = Math.max(12, Math.min(caret.left, document.documentElement.clientWidth - width - 12));
  menu.style.left = `${left + window.scrollX}px`;
  menu.style.top = `${(isBelow ? caret.bottom + 6 : caret.top - height - 6) + window.scrollY}px`;
}
