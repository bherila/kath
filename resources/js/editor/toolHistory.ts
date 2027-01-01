import type { PuckAction, UiState } from '@puckeditor/core';
import { createContext, useEffect, useState } from 'react';

import { type BlockType, definitions } from './fields';

interface ToolHistory {
  recent: BlockType[];
  inserted?: { id: string; type: BlockType };
}

export const ToolHistoryContext = createContext<ToolHistory>({ recent: [] });

function isTool(value: unknown): value is BlockType {
  return typeof value === 'string' && Object.hasOwn(definitions, value);
}

function load(key: string): BlockType[] {
  try {
    const types: unknown = JSON.parse(localStorage.getItem(key) ?? '[]');
    if (Array.isArray(types)) return [...new Set(types.filter(isTool))].slice(0, 3);
  } catch {
    // The toolbox still works when device preferences are unavailable.
  }
  return [];
}

/** Puck reports both clicks and drops here. Moving or editing an existing block doesn't count. */
export function useToolHistory(owner: string) {
  const key = 'recent-blocks:' + owner;
  const [history, setHistory] = useState<ToolHistory>(() => ({ recent: load(key) }));
  function onAction(action: PuckAction) {
    if (action.type !== 'insert') return;
    const { componentType: type, id } = action;
    if (!id || !isTool(type)) return;
    setHistory(({ recent }) => ({
      inserted: { id, type },
      recent: [type, ...recent.filter((item) => item !== type)].slice(0, 3),
    }));
  }
  useEffect(() => {
    if (!history.inserted) return;
    try {
      localStorage.setItem(key, JSON.stringify(history.recent));
    } catch {
      // Continue with in-memory history.
    }
  }, [history, key]);
  return { history, onAction };
}

// Layout containers and automatic lists already work with their defaults.
export function settingsFor(type: BlockType, phone: boolean): Partial<UiState> | undefined {
  if (type === 'Columns' || type === 'Section' || type === 'LatestPosts' || type === 'RelatedPosts') return;
  return phone ? { plugin: { current: 'fields' }, leftSideBarVisible: true } : { rightSideBarVisible: true };
}
