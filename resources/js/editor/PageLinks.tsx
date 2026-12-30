import { createContext, useContext, useId, useRef, useState } from 'react';

import type { TagField } from './tagField';
import { TagInput } from './TagInput';

export interface PageTarget {
  id: string;
  title: string;
  path: string;
  published: boolean;
}

export const Targets = createContext<PageTarget[]>([]);

interface MarkdownFieldProps {
  value: string;
  onChange: (text: string) => void;
  field: { label: string; placeholder?: string; max: number };
}

export function escapeLabel(text: string) {
  return text.replaceAll(/([\\[\]*_\x60<>])/g, '\\$1').replaceAll(/\s+/g, ' ');
}

/** A heading, caption or other short text. */
export function LineField({ value, onChange, field }: MarkdownFieldProps) {
  return <TagInput label={field.label} value={value} max={field.max} placeholder={field.placeholder ?? ''} isOneLine onChange={onChange} />;
}

export function MarkdownField({ value, onChange, field }: MarkdownFieldProps) {
  const targets = useContext(Targets);
  const input = useRef<TagField>(null);
  const [choice, setChoice] = useState('');
  const [message, setMessage] = useState('');
  const fieldId = useId();
  const insert = () => {
    const target = targets.find((item) => item.id === choice);
    const area = input.current;
    if (!target || !area) return;
    let { start, end } = area.getSelection();
    // When the caret is in an existing link, keep its label and replace just its destination.
    const existing = [...value.matchAll(/\[(?:\\.|[^\]\\\n])*\]\([^)\n]*\)/g)].find(
      (match) => match.index <= start && end <= match.index + match[0].length && start < match.index + match[0].length,
    );
    let replacement: string;
    if (existing) {
      start = existing.index + existing[0].lastIndexOf('](') + 1 + 1;
      end = existing.index + existing[0].length - 1;
      replacement = 'page:' + target.id;
    } else {
      const label = value.slice(start, end) || target.title;
      replacement = '[' + escapeLabel(label) + '](page:' + target.id + ')';
    }
    const next = value.slice(0, start) + replacement + value.slice(end);
    if (next.length > field.max) {
      setMessage('Shorten this text before adding a link.');
      return;
    }
    onChange(next);
    setChoice('');
    setMessage(target.published ? 'Linked to ' + target.path : 'This destination is a draft. Publish it before publishing this link.');
    const caret = start + replacement.length + (existing ? 1 : 0);
    requestAnimationFrame(() => {
      if (input.current === area) {
        area.select(caret);
      }
    });
  };

  return (
    <div className="page-links">
      <TagInput label={field.label} value={value} max={field.max} placeholder={field.placeholder ?? ''} fieldRef={input} onChange={onChange} />
      <label htmlFor={fieldId + '-target'}>Link to a page or post</label>
      <select id={fieldId + '-target'} value={choice} onChange={(event) => setChoice(event.target.value)}>
        <option value="">Choose a destination…</option>
        {targets.map((target) => (
          <option key={target.id} value={target.id}>
            {target.title} · {target.path}{target.published ? '' : ' (draft)'}
          </option>
        ))}
      </select>
      <button className="upload-button" type="button" disabled={!choice} onClick={insert}>Insert or update link</button>
      <p>Select text to link it, or click inside a page link to change its destination. For other sites use [text](https://…).</p>
      <span role="status">{message}</span>
    </div>
  );
}
