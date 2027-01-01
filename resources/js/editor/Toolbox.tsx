import { type Content, createUsePuck, Drawer, useGetPuck } from '@puckeditor/core';
import { createContext, type ReactNode, useContext, useState } from 'react';

import { type BlockType, definitions } from './fields';
import { ToolHistoryContext } from './toolHistory';

interface Tool {
  name: string;
  /** Other words that find it. */
  words?: string;
  /** Drawn on a 48 by 32 grid. "is-fill" is tinted and "is-solid" is filled in. */
  drawing: ReactNode;
}

export const tools: Record<BlockType, Tool> = {
  Markdown: { name: 'Text', drawing: <path d="M8 7h18M8 14h32M8 20h32M8 26h22" /> },
  Photo: {
    name: 'Image + text',
    drawing: (
      <>
        <rect className="is-fill" x="5" y="6" width="19" height="20" rx="2" />
        <path className="is-fill" d="m8 22 5-7 4 4 2-2 3 5z" />
        <path d="M29 9h14M29 16h14M29 23h9" />
      </>
    ),
  },
  Gallery: {
    name: 'Gallery',
    drawing: (
      <>
        <path className="is-fill" d="M7 3h13q2 0 2 2v7q0 2-2 2H7q-2 0-2-2V5q0-2 2-2zM28 18h13q2 0 2 2v7q0 2-2 2H28q-2 0-2-2v-7q0-2 2-2z" />
        <path d="M28 3h13q2 0 2 2v7q0 2-2 2H28q-2 0-2-2V5q0-2 2-2zM7 18h13q2 0 2 2v7q0 2-2 2H7q-2 0-2-2v-7q0-2 2-2z" />
      </>
    ),
  },
  File: {
    name: 'File',
    drawing: (
      <>
        <path d="M16 3h11l6 6v20H16zM27 3v6h6" />
        <path d="M24.500 14v9m-3.500-3.500 3.500 3.500 3.500-3.500" />
      </>
    ),
  },
  Columns: {
    name: 'Columns',
    drawing: (
      <>
        <rect className="is-fill" x="5" y="4" width="17" height="24" rx="2" />
        <rect x="26" y="4" width="17" height="24" rx="2" />
      </>
    ),
  },
  Section: {
    name: 'Section',
    drawing: (
      <>
        <rect className="is-fill" x="4" y="5" width="40" height="22" rx="2" />
        <path d="M11 12h16M11 19h26" />
      </>
    ),
  },
  SharedPart: {
    name: 'Shared part',
    drawing: (
      <>
        <rect className="is-fill" x="5" y="9" width="16" height="14" rx="2" />
        <rect x="29" y="3" width="14" height="10" rx="2" />
        <rect x="29" y="19" width="14" height="10" rx="2" />
        <path d="m21 14 8-6M21 18l8 6" />
      </>
    ),
  },
  Track: {
    name: 'Map',
    words: 'gpx track route places pins',
    drawing: (
      <>
        <path strokeDasharray="1 4" d="M8 26c8 2 6-10 13-10s6 6 11 4 2-10 8-12" />
        <circle className="is-solid" cx="8" cy="26" r="3" />
        <circle className="is-solid" cx="40" cy="8" r="3" />
      </>
    ),
  },
  TripFacts: {
    name: 'Trip facts',
    drawing: (
      <>
        <rect className="is-fill" x="4" y="6" width="12" height="20" rx="2" />
        <rect x="18" y="6" width="12" height="20" rx="2" />
        <rect className="is-fill" x="32" y="6" width="12" height="20" rx="2" />
        <path d="M8 20h4M22 20h4M36 20h4" />
      </>
    ),
  },
  LatestPosts: {
    name: 'Latest',
    drawing: (
      <>
        <circle className="is-fill" cx="13" cy="16" r="9" />
        <path d="M13 11v5l3 2M28 9h15M28 16h15M28 23h10" />
      </>
    ),
  },
  FeaturedTrips: {
    name: 'Featured',
    drawing: (
      <>
        <path className="is-fill" d="m15 5 3.200 6.700 7.300 1-5.300 5.100 1.300 7.200-6.500-3.500L8.500 25l1.300-7.200-5.300-5.100 7.300-1z" />
        <path d="M31 12h12M31 19h9" />
      </>
    ),
  },
  CategoryPosts: {
    name: 'By category',
    drawing: (
      <>
        <path className="is-fill" d="M5 8h10l6 8-6 8H5z" />
        <path d="M28 9h15M28 16h15M28 23h10" />
      </>
    ),
  },
  RelatedPosts: {
    name: 'Related',
    drawing: (
      <>
        <rect className="is-fill" x="4" y="9" width="13" height="14" rx="2" />
        <rect x="31" y="9" width="13" height="14" rx="2" />
        <path d="M20 13h8m-3-3 3 3-3 3M28 20h-8" />
      </>
    ),
  },
  CollectionList: {
    name: 'List',
    drawing: (
      <>
        <circle className="is-solid" cx="9" cy="7" r="2.500" />
        <circle className="is-solid" cx="9" cy="16" r="2.500" />
        <circle className="is-solid" cx="9" cy="25" r="2.500" />
        <path d="M17 7h24M17 16h24M17 25h16" />
      </>
    ),
  },
  Progress: {
    name: 'Progress',
    drawing: (
      <>
        <rect className="is-fill" x="4" y="13" width="40" height="8" rx="4" />
        <path d="M8 17h18" strokeWidth="8" strokeLinecap="round" />
      </>
    ),
  },
};

export const groups: Record<string, BlockType[]> = {
  'Text and media': ['Markdown', 'Photo', 'Gallery', 'File'],
  Layout: ['Columns', 'Section', 'SharedPart'],
  Trips: ['Track', 'TripFacts', 'LatestPosts', 'FeaturedTrips', 'CategoryPosts', 'RelatedPosts'],
  Collections: ['CollectionList', 'Progress'],
};

/** Searches the names on the tiles, the full names and the groups. */
export function find(search: string): [string, BlockType[]][] {
  const words = search.trim().toLowerCase();
  return Object.entries(groups)
    .map(([group, types]): [string, BlockType[]] => [
      group,
      types.filter((type) => `${tools[type].name} ${tools[type].words ?? ''} ${definitions[type].label} ${group}`.toLowerCase().includes(words)),
    ])
    .filter(([, types]) => types.length > 0);
}

const ROOT = 'root:default-zone';

interface Place {
  index: number;
  zone: string;
}

interface Page {
  content: Content;
  selected: { index: number; zone?: string } | null;
  getItemById: (id: string) => { type: string } | undefined;
  getSelectorForId: (id: string) => Place | undefined;
}

/** Below the selected block, or below the nearest block around it that can have this one beside it. */
export function placeFor(type: BlockType, { content, selected, getItemById, getSelectorForId }: Page): Place {
  let place = selected && { index: selected.index, zone: selected.zone ?? ROOT };
  while (place) {
    const { index, zone } = place;
    if (zone === ROOT) return { index: index + 1, zone };
    const split = zone.lastIndexOf(':');
    const parent = zone.slice(0, split);
    const field = definitions[getItemById(parent)?.type as BlockType]?.fields[zone.slice(split + 1)];
    if (field?.type === 'slot' && field.allow.includes(type)) return { index: index + 1, zone };
    place = getSelectorForId(parent) ?? null;
  }
  return { index: content.length, zone: ROOT };
}

const usePuck = createUsePuck();

const AddContext = createContext<(type: BlockType) => void>(() => {});

/** Puck passes the block type as the name. It needs the same component each time, or the button loses focus. */
function ToolButton({ name }: { name: string }) {
  const add = useContext(AddContext);
  const type = name as BlockType;
  return (
    <div className="tool">
      <button type="button" onClick={() => add(type)}>
        <svg viewBox="0 0 48 32" aria-hidden="true">{tools[type].drawing}</svg>
        {tools[type].name}
      </button>
      {/* Puck never starts a drag on a button, so this takes the mouse and touch. */}
      <span aria-hidden="true" title={definitions[type].label} onClick={() => add(type)} />
    </div>
  );
}

export function Toolbox() {
  const [search, setSearch] = useState('');
  const [added, setAdded] = useState('');
  const dispatch = usePuck((puck) => puck.dispatch);
  const getPuck = useGetPuck();
  const { recent } = useContext(ToolHistoryContext);
  const found = find(search);
  if (recent.length && !search.trim()) found.unshift(['Recently used', recent]);

  function add(type: BlockType): void {
    const { appState, getItemById, getSelectorForId } = getPuck();
    const { index, zone } = placeFor(type, { content: appState.data.content, selected: appState.ui.itemSelector, getItemById, getSelectorForId });
    const id = `${type}-${crypto.randomUUID()}`;
    dispatch({ type: 'insert', componentType: type, destinationIndex: index, destinationZone: zone, id });
    dispatch({ type: 'setUi', ui: { itemSelector: { index, zone } }, recordHistory: false });
    setAdded(`${tools[type].name} added.`);
    setTimeout(() => {
      const canvas = document.querySelector<HTMLIFrameElement>('#preview-frame')?.contentDocument;
      canvas?.querySelector(`[data-puck-component="${CSS.escape(id)}"]`)?.scrollIntoView({ block: 'nearest' });
    }, 100);
  }

  return (
    <AddContext.Provider value={add}>
      <div className="toolbox">
        <input type="search" className="toolbox-search" aria-label="Find a block" placeholder="Find a block" value={search} onChange={(event) => setSearch(event.target.value)} />
        {found.map(([group, types]) => (
          <section key={group} aria-label={group}>
            <h2>{group}</h2>
            <Drawer>
              {types.map((type) => (
                <Drawer.Item key={type} name={type} label={tools[type].name}>
                  {ToolButton}
                </Drawer.Item>
              ))}
            </Drawer>
          </section>
        ))}
        {found.length === 0 && <p>No block with that name.</p>}
        <p className="sr-only" role="status">{added}</p>
      </div>
    </AddContext.Provider>
  );
}
