import type { Field } from '@puckeditor/core';

import blocks from './blocks.json';
import { CollectionField, CollectionFieldField } from './CollectionList';
import { LineField, MarkdownField } from './PageLinks';
import { SharedField } from './SharedPart';
import { CategoryField, FeaturedField } from './TripLists';
import { FileField, PhotoField, PhotosField, TrackField } from './UploadFields';

interface TextDefinition {
  type: 'text' | 'textarea';
  label: string;
  max: number;
  placeholder?: string;
  /** Without tags, because the text describes one photo. */
  plain?: boolean;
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

interface UploadDefinition {
  type: 'photo' | 'photos' | 'file' | 'track';
  label: string;
}

const uploadFields = { photo: PhotoField, photos: PhotosField, file: FileField, track: TrackField };

interface TripDefinition {
  type: 'category' | 'trips' | 'component' | 'collection';
  label: string;
  max?: number;
}

/** A field of the collection chosen in the same block. */
interface CollectionFieldDefinition {
  type: 'collection-field';
  label: string;
  /** What leaving it empty means. */
  empty: string;
  types: string[];
}

export type FieldDefinition = (
  TripDefinition | UploadDefinition | TextDefinition | NumberDefinition | ChoiceDefinition | SlotDefinition | CollectionFieldDefinition
) & {
  /** The value another setting needs for this one to matter. */
  when?: Record<string, string>;
};

export interface BlockDefinition {
  label: string;
  fields: Record<string, FieldDefinition>;
}

export type BlockType = keyof typeof blocks;

export const definitions = blocks as unknown as Record<BlockType, BlockDefinition>;

export function buildFields({ fields }: BlockDefinition): Record<string, Field> {
  return Object.fromEntries(
    Object.entries(fields).map(([name, { when: _when, ...field }]) => {
      if (field.type === 'collection-field') {
        return [name, { ...field, type: 'custom', key: field.type, render: CollectionFieldField } as unknown as Field];
      }
      if (field.type === 'collection') {
        return [name, { ...field, type: 'custom', key: field.type, render: CollectionField } as unknown as Field];
      }
      if (field.type === 'component') {
        return [name, { ...field, type: 'custom', key: field.type, render: SharedField } as unknown as Field];
      }
      if (field.type === 'trips' || field.type === 'category') {
        const render = field.type === 'trips' ? FeaturedField : CategoryField;
        return [name, { ...field, type: 'custom', key: field.type, render } as unknown as Field];
      }
      if (field.type === 'textarea') {
        return [name, { ...field, type: 'custom', key: 'markdown', render: MarkdownField } as unknown as Field];
      }
      if (field.type === 'text') {
        if (!field.plain) {
          return [name, { ...field, type: 'custom', key: 'line', render: LineField } as unknown as Field];
        }
        // Puck has no length limit. The server checks it and names the field.
        const { max: _max, plain: _plain, ...rest } = field;
        return [name, rest as Field];
      }
      if (field.type === 'photo' || field.type === 'photos' || field.type === 'file' || field.type === 'track') {
        return [name, { type: 'custom', key: field.type, label: field.label, render: uploadFields[field.type] } as unknown as Field];
      }
      return [name, field as Field];
    }),
  );
}

/** Leaves out settings that do nothing with the block's other settings. Older blocks may lack a setting. */
export function relevantFields({ fields }: BlockDefinition, built: Record<string, Field>, props: Record<string, unknown>): Record<string, Field> {
  return Object.fromEntries(
    Object.entries(built).filter(([name]) => Object.entries(fields[name]?.when ?? {}).every(([other, needed]) => {
      const setting = fields[other];
      const first = setting && 'options' in setting ? setting.options[0]?.value : undefined;
      return (props[other] ?? first) === needed;
    })),
  );
}

/** What a new block starts with: the first choice in each list, and nothing filled in. */
export function defaultProps({ fields }: BlockDefinition): Record<string, unknown> {
  return Object.fromEntries(
    Object.entries(fields).map(([name, field]) => {
      switch (field.type) {
        case 'slot':
        case 'trips':
        case 'photos':
          return [name, []];
        case 'number':
        case 'photo':
        case 'file':
        case 'track':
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
