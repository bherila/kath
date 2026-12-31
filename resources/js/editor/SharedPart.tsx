import { Panel } from 'bwh-ui';
import { createContext, useContext } from 'react';

export interface LayoutSettings {
  template: string;
  collections?: {
    id: string;
    title: string;
    url: string;
    /** Whether trips can choose its items. */
    counted?: boolean;
    /** Only the fields that a block can use. */
    fields?: { id: string; label: string; type: string }[];
  }[];
  components: { id: string; name: string; summary: string; edit: string }[];
}

export const SharedContext = createContext<LayoutSettings>({ template: '', components: [] });

interface SharedFieldProps {
  value: string;
  onChange: (id: string) => void;
}

export function SharedField({ value, onChange }: SharedFieldProps) {
  const { components } = useContext(SharedContext);
  const selected = components.find((item) => item.id === value);
  return (
    <div className="page-links">
      <label>
        Shared component
        <select value={selected?.id ?? ''} onChange={(event) => onChange(event.target.value)}>
          <option value="">Choose a component…</option>
          {components.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
        </select>
      </label>
      {selected && (
        <>
          <a className="link" href={selected.edit} target="_blank" rel="noopener">Edit {selected.name} ↗</a>
          <p>Publishing this component updates every page where it appears.</p>
        </>
      )}
    </div>
  );
}

interface SharedPartProps {
  id: string;
  component: string;
  puck: { isEditing: boolean };
}

export function SharedPart({ id, component, puck }: SharedPartProps) {
  const { components } = useContext(SharedContext);
  // A saved page references only its block ID. The server resolves the published instance.
  if (!puck.isEditing) return <div data-shared-part={id} />;
  const selected = components.find((item) => item.id === component);
  return (
    <Panel compact>
      <strong className="text-ui-heading">{selected?.name ?? 'Shared component'}</strong>
      <p>{selected?.summary ?? 'Select this block to choose a published component.'}</p>
    </Panel>
  );
}
