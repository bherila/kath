import type { Field } from '@puckeditor/core';

import blocks from './blocks.json';

interface TextDefinition {
  type: 'text' | 'textarea';
  label: string;
  max: number;
  placeholder?: string;
}

interface NumberDefinition {
  type: 'number';
  label: string;
  min: number;
  max: number;
  step: number;
}

interface ChoiceDefinition {
  type: 'select' | 'radio';
  label: string;
  options: { value: string; label: string }[];
}

interface SlotDefinition {
  type: 'slot';
  label: string;
  allow: string[];
}

export type FieldDefinition = TextDefinition | NumberDefinition | ChoiceDefinition | SlotDefinition;

export interface BlockDefinition {
  label: string;
  fields: Record<string, FieldDefinition>;
}

export type BlockType = keyof typeof blocks;

export const definitions = blocks as unknown as Record<BlockType, BlockDefinition>;

export function buildFields({ fields }: BlockDefinition): Record<string, Field> {
  return Object.fromEntries(
    Object.entries(fields).map(([name, field]) => {
      if (field.type === 'text' || field.type === 'textarea') {
        // Puck has no length limit. The server checks it and names the field.
        const { max: _max, ...rest } = field;
        return [name, rest as Field];
      }
      return [name, field as Field];
    }),
  );
}

/** What a new block starts with: the first choice in each list, and nothing filled in. */
export function defaultProps({ fields }: BlockDefinition): Record<string, unknown> {
  return Object.fromEntries(
    Object.entries(fields).map(([name, field]) => {
      switch (field.type) {
        case 'slot':
          return [name, []];
        case 'number':
          return [name, null];
        case 'select':
        case 'radio':
          return [name, field.options[0]?.value];
        default:
          return [name, ''];
      }
    }),
  );
}
