import blocks from './blocks.json';

export type PresetType = 'Gallery' | 'Track';

export interface Preset {
  id: number;
  name: string;
  settings: Record<string, string>;
}

/** Copy only display choices in either direction, including for older drafts. */
export function displayChoices(type: PresetType, props: Record<string, unknown>): Record<string, string> {
  const block = blocks[type];
  const fields: Record<string, { type: string; options?: { value: string }[] }> = block.fields;
  const settings: Record<string, string> = {};
  for (const key of block.preset) {
    const options = fields[key]?.options;
    const value = props[key] ?? options?.[0]?.value;
    if (typeof value !== 'string' || !options?.some((option) => option.value === value)) {
      throw new Error('These display settings have changed. Reload the editor and try again.');
    }
    settings[key] = value;
  }
  return settings;
}
