import { createContext, type RefObject, useContext, useEffect, useId, useRef } from 'react';

import { createTagField, type TagChoice, type TagField } from './tagField';

/** What the menu offers in this story. Empty where blocks are turned into HTML. */
export const TagContext = createContext<TagChoice[]>([]);

interface TagInputProps {
  value: string;
  onChange: (text: string) => void;
  label: string;
  /** Read out but not shown, where the photo beside it makes the field clear. */
  isLabelHidden?: boolean;
  placeholder?: string;
  max: number;
  isOneLine?: boolean;
  /** Gives the parent the field, to insert a link where the caret is. */
  fieldRef?: RefObject<TagField | null>;
}

export function TagInput({ value, onChange, label, isLabelHidden = false, placeholder = '', max, isOneLine = false, fieldRef }: TagInputProps) {
  const choices = useContext(TagContext);
  const id = useId();
  const root = useRef<HTMLDivElement>(null);
  const field = useRef<TagField | null>(null);
  // The field outlives renders, so it reads the current value and handler from here.
  const latest = useRef({ value, onChange });
  // Reported texts that have not come back as the value yet. Fast typing gets ahead of it.
  const sent = useRef<string[]>([]);
  useEffect(() => {
    latest.current.onChange = onChange;
  });
  useEffect(() => {
    const echo = sent.current.lastIndexOf(value);
    sent.current.splice(0, echo === -1 ? sent.current.length : echo + 1);
    if (echo === -1) {
      latest.current.value = value;
      field.current?.setText(value);
    }
  }, [value]);

  useEffect(() => {
    if (!root.current) return undefined;
    const created = createTagField({
      root: root.current,
      id,
      choices,
      value: latest.current.value,
      placeholder,
      max,
      isOneLine,
      labelledBy: `${id}-label`,
      onChange: (text) => {
        latest.current.value = text;
        sent.current.push(text);
        latest.current.onChange(text);
      },
    });
    field.current = created;
    if (fieldRef) fieldRef.current = created;
    return () => {
      field.current = null;
      if (fieldRef) fieldRef.current = null;
      created.destroy();
    };
  }, [id, choices, placeholder, max, isOneLine, fieldRef]);

  return (
    <div className={isOneLine ? 'tag-input' : 'tag-input is-tall'}>
      <div className="tag-row">
        {/* The field is not a form control, so a label element can't name it. */}
        <span id={`${id}-label`} className={isLabelHidden ? 'sr-only' : ''}>{label}</span>
        <button type="button" className="tag-insert" aria-haspopup="listbox" aria-label={`Insert field in ${label}`} onClick={() => field.current?.insert()}>
          Insert field
        </button>
      </div>
      <div ref={root} />
    </div>
  );
}

/** On the canvas, tags read as they will on the page. The saved HTML keeps them for the server to fill. */
export function useTags(isEditing: boolean, format: (text: string) => string = (text) => text): (text: string) => string {
  const choices = useContext(TagContext);
  if (!isEditing) return (text) => text;

  return (text) => text.replaceAll(/\{([^{}]+)\}/g, (match, id: string) => {
    const choice = choices.find((item) => item.id === id);
    return choice ? format(choice.value || `[${choice.label}]`) : match;
  });
}
