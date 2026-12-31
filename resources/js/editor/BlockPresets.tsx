import { createUsePuck, useGetPuck } from '@puckeditor/core';
import { useEffect, useState } from 'react';

import { csrfToken } from './csrfToken';
import { displayChoices, type Preset, type PresetType } from './presets';

const useSelection = createUsePuck();

export function BlockPresets() {
  const item = useSelection((state) => state.selectedItem);
  if (item?.type !== 'Gallery' && item?.type !== 'Track') return null;
  return <Picker key={item.props.id} type={item.type} blockId={item.props.id} />;
}

interface PickerProps {
  type: PresetType;
  blockId: string;
}

function Picker({ type, blockId }: PickerProps) {
  const [open, setOpen] = useState(false);
  return (
    <details className="border-b border-border p-4 text-sm" onToggle={(event) => setOpen(event.currentTarget.open)}>
      <summary className="cursor-pointer font-medium">Display presets</summary>
      {open && <PresetList type={type} blockId={blockId} />}
    </details>
  );
}

function PresetList({ type, blockId }: PickerProps) {
  const getPuck = useGetPuck();
  const [items, setItems] = useState<Preset[]>([]);
  const [selected, setSelected] = useState('');
  const [name, setName] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(true);
  const preset = items.find((item) => String(item.id) === selected);
  const url = `/admin/block-presets/${type}`;

  useEffect(() => {
    const controller = new AbortController();
    void fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' }, redirect: 'error' })
      .then(async (response) => {
        if (!response.ok) throw new Error();
        setItems(await response.json() as Preset[]);
      }).catch(() => {
        if (!controller.signal.aborted) setMessage('Could not load presets. Reopen this panel when online.');
      }).finally(() => setBusy(false));
    return () => controller.abort();
  }, [url]);

  function apply() {
    const { getItemById, getSelectorForId, dispatch } = getPuck();
    const block = getItemById(blockId);
    const place = getSelectorForId(blockId);
    if (!preset || !block || !place || block.type !== type) return;
    try {
      const props = { ...block.props, ...displayChoices(type, preset.settings) };
      dispatch({ type: 'replace', destinationIndex: place.index, destinationZone: place.zone, data: { ...block, props } });
      setMessage('Applied to this block.');
    } catch {
      setMessage('Could not apply this preset. Reload the editor and try again.');
    }
  }

  async function change(removing?: Preset) {
    const block = getPuck().getItemById(blockId);
    if (!block || block.type !== type) return;
    if (removing && !window.confirm(`Delete “${removing.name}” for all editors of this site? Existing blocks will keep their settings.`)) return;
    setBusy(true);
    setMessage('');
    try {
      const response = await fetch(removing ? `${url}/${removing.id}` : url, {
        redirect: 'error',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrfToken() },
        ...(removing
          ? { method: 'DELETE' }
          : { method: 'POST', body: JSON.stringify({ name: name.trim(), settings: displayChoices(type, block.props) }) }),
      });
      if (response.status === 422) {
        const error = await response.json() as { message: string };
        setMessage(error.message);
        return;
      }
      if (!response.ok) throw new Error();
      if (removing) {
        setItems(items.filter((item) => item.id !== removing.id));
        setSelected('');
        setMessage('Preset deleted.');
      } else {
        const saved = await response.json() as Preset;
        setItems([...items, saved].sort((a, b) => a.name.localeCompare(b.name)));
        setSelected(String(saved.id));
        setName('');
        setMessage('Saved for all editors of this site.');
      }
    } catch {
      setMessage('Could not confirm the change. Reopen the panel to check the saved presets.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mt-3 grid min-w-0 gap-2">
      <p className="field-hint">Shared with this site’s editors. Only display settings are copied.</p>
      {items.length > 0 && (
        <>
          <select className="field min-w-0" aria-label="Saved preset" disabled={busy} value={selected} onChange={(event) => { setSelected(event.target.value); setMessage(''); }}>
            <option value="">Choose a preset</option>
            {items.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select>
          <div className="flex flex-wrap gap-2">
            <button className="upload-button" type="button" disabled={!preset || busy} onClick={apply}>Apply</button>
            <button className="upload-button" type="button" disabled={!preset || busy} onClick={() => void change(preset)}>Delete</button>
          </div>
        </>
      )}
      <input className="field min-w-0" aria-label="New preset name" placeholder="New preset name" maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />
      <button className="upload-button" type="button" disabled={!name.trim() || busy} onClick={() => void change()}>Save current settings</button>
      <p role="status" className="field-hint">{busy ? 'Working…' : message}</p>
    </div>
  );
}
