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

interface ListProps {
  id: string;
  collection: string;
  heading: string;
  puck: { isEditing: boolean };
}

export function CollectionList({ id, collection, heading, puck }: ListProps) {
  const { collections = [] } = useContext(SharedContext);
  const fill = useTags(puck.isEditing);
  if (!puck.isEditing) return <div data-collection-list={id} />;
  const active = collections.find((item) => item.id === collection);
  if (!active) return <p className="block-empty">Choose a published collection.</p>;
  return (
    <section>
      {heading && <h2 className="mb-3 text-2xl font-semibold">{fill(heading)}</h2>}
      <iframe title={active.title + ' preview'} className="h-80 w-full rounded-lg border border-border" src={'/admin/collections/' + active.id + '/cards'} />
    </section>
  );
}
