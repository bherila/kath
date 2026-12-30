// A write is durable only once the transaction (not just the request) completes.
type Table = 'drafts' | 'articles';
let opening: Promise<IDBDatabase> | undefined;

function database(): Promise<IDBDatabase> {
  opening ??= new Promise<IDBDatabase>((resolve, reject) => {
    const request = indexedDB.open('local-copies', 1);
    request.onupgradeneeded = () => {
      request.result.createObjectStore('drafts');
      request.result.createObjectStore('articles');
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
  return opening;
}

async function transaction<T>(table: Table, mode: IDBTransactionMode, run: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await database();
  return new Promise((resolve, reject) => {
    const tx = db.transaction(table, mode);
    const request = run(tx.objectStore(table));
    tx.oncomplete = () => resolve(request.result);
    tx.onabort = () => reject(tx.error);
  });
}

export function read<T>(table: Table, key: string): Promise<T | undefined> {
  return transaction(table, 'readonly', (store) => store.get(key));
}

export function keys(table: Table): Promise<string[]> {
  return transaction(table, 'readonly', (store) => store.getAllKeys()) as Promise<string[]>;
}

export async function write(table: Table, key: string, value: unknown): Promise<void> {
  await transaction(table, 'readwrite', (store) => store.put(value, key));
}

export async function remove(table: Table, key: string): Promise<void> {
  await transaction(table, 'readwrite', (store) => store.delete(key));
}
