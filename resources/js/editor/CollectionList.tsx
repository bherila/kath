import { createUsePuck } from '@puckeditor/core';
import { useContext } from 'react';

import { SharedContext } from './SharedPart';
import { useTags } from './TagInput';

interface PickerProps {
  value: string;
  onChange: (id: string) => void;
}

export function CollectionField({ value, onChange }: PickerProps) {
  const { collections = [] } = useContext(SharedContext);
  const active = collections.find((item) => item.id === value);
  return (
    <div className="page-links">
      <label>
        Collection
        <select value={active?.id ?? ''} onChange={(event) => onChange(event.target.value)}>
          <option value="">Choose a collection…</option>
          {collections.map((item) => <option key={item.id} value={item.id}>{item.title}</option>)}
        </select>
      </label>
      {active && <a className="link" href={active.url} target="_blank" rel="noopener">Manage {active.title} ↗</a>}
      <p>Edit the shared card, filter and order in Collections. Empty lists disappear for readers.</p>
    </div>
  );
}

const usePuck = createUsePuck();

interface FieldPickerProps {
  value: string;
  onChange: (id: string) => void;
  field: { label: string; empty: string; types: string[] };
}

/** Puck gives a setting only its own value, so the collection comes from the selected block. */
export function CollectionFieldField(props: FieldPickerProps) {
  const collection = usePuck((puck) => puck.selectedItem?.props.collection as string | undefined);
  return <FieldPicker {...props} collection={collection} />;
}

export function FieldPicker({ value, onChange, field, collection }: FieldPickerProps & { collection: string | undefined }) {
  const { collections = [] } = useContext(SharedContext);
  const active = collections.find((item) => item.id === collection);
  const choices = active?.fields?.filter((item) => field.types.includes(item.type)) ?? [];
  return (
    <div className="page-links">
      <label>
        {field.label}
        <select disabled={!active} value={choices.some((item) => item.id === value) ? value : ''} onChange={(event) => onChange(event.target.value)}>
          <option value="">{field.empty}</option>
          {choices.map((item) => <option key={item.id} value={item.id}>{item.label}</option>)}
        </select>
      </label>
      {active && field.types.includes('location') && choices.length === 0 && (
        <p>{active.title} has no map location yet. Add that field in Collections.</p>
      )}
    </div>
  );
}

interface BoundProps {
  id: string;
  collection: string;
  puck: { isEditing: boolean };
}

interface PreviewProps extends BoundProps {
  heading?: string;
  settings: Record<string, string>;
  hint?: string | undefined;
  height: string;
}

/** Only a marker is saved. Readers always get the collection as it is when they open the page. */
function CollectionBlock({ id, collection, heading, settings, hint, height, puck }: PreviewProps) {
  const { collections = [] } = useContext(SharedContext);
  const fill = useTags(puck.isEditing);
  if (!puck.isEditing) return <div data-collection-list={id} />;
  const active = collections.find((item) => item.id === collection);
  if (!active) return <p className="block-empty">Choose a published collection.</p>;
  if (hint) return <p className="block-empty">{hint}</p>;
  const query = new URLSearchParams(Object.entries(settings).filter(([, value]) => value)).toString();
  return (
    <section>
      {heading && <h2 className="mb-3 text-2xl font-semibold">{fill(heading)}</h2>}
      <iframe title={active.title + ' preview'} className={height + ' w-full rounded-lg border border-border'} src={'/admin/collections/' + active.id + '/cards' + (query && '?' + query)} />
    </section>
  );
}

interface ListProps extends BoundProps {
  heading: string;
  view?: string;
  group?: string;
  words?: string;
}

export function CollectionList({ view, group = '', words = '', ...block }: ListProps) {
  return <CollectionBlock {...block} height="h-80" settings={view === 'table' ? { view, group, words } : {}} />;
}

export function Progress({ group = '', words = '', ...block }: ListProps) {
  const { collections = [] } = useContext(SharedContext);
  const active = collections.find((item) => item.id === block.collection);
  const hint = active && !active.counted ? `Progress counts items that trips choose. Add a field for ${active.title} to Trips first.` : undefined;
  return <CollectionBlock {...block} height={group ? 'h-80' : 'h-32'} hint={hint} settings={{ type: 'Progress', group, words }} />;
}

interface PlacesProps extends BoundProps {
  place: string;
  height: string;
}

export function Places({ place, height, ...block }: PlacesProps) {
  const { collections = [] } = useContext(SharedContext);
  const active = collections.find((item) => item.id === block.collection);
  const hint = active && !active.fields?.some((field) => field.type === 'location') ? `${active.title} has no map location yet. Add that field in Collections.` : undefined;
  return <CollectionBlock {...block} height={height === 'large' ? 'h-[44rem]' : height === 'small' ? 'h-88' : 'h-[32rem]'} hint={hint} settings={{ type: 'Track', place, height }} />;
}
