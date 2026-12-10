// Offline queue for register and score changes. Changes are written to
// IndexedDB first, then sent to the server's sync endpoint, which applies
// each client_id once. Works across page reloads and lost connections.
const DB_NAME = 'figureedu-offline';
const STORE = 'changes';

function open() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, 1);
        req.onupgradeneeded = () => {
            const store = req.result.createObjectStore(STORE, { keyPath: 'client_id' });
            store.createIndex('queue', 'queue');
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

async function tx(mode, fn) {
    const db = await open();
    return new Promise((resolve, reject) => {
        const t = db.transaction(STORE, mode);
        const result = fn(t.objectStore(STORE));
        t.oncomplete = () => resolve(result?.result ?? result);
        t.onerror = () => reject(t.error);
    });
}

export const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + Math.random().toString(36).slice(2));

export async function add(queue, change) {
    const item = { ...change, queue, client_id: change.client_id ?? uuid(), queued_at: Date.now() };
    await tx('readwrite', (s) => s.put(item));
    return item;
}

export async function all(queue) {
    return tx('readonly', (s) => s.index('queue').getAll(queue));
}

export async function remove(ids) {
    return tx('readwrite', (s) => ids.forEach((id) => s.delete(id)));
}

/**
 * Send everything queued under `queue` to `url`. Returns
 * { sent, rejected: [{client_id, message}], pending, status }.
 */
export async function flush(queue, url) {
    const items = await all(queue);
    if (!items.length || !navigator.onLine) return { sent: 0, rejected: [], pending: items.length };

    const token = document.querySelector('meta[name=csrf-token]')?.content;
    let res;
    try {
        res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ changes: items.map(({ queue: _q, queued_at: _t, ...rest }) => rest) }),
        });
    } catch (e) {
        return { sent: 0, rejected: [], pending: items.length, status: 0 };
    }
    if (!res.ok) return { sent: 0, rejected: [], pending: items.length, status: res.status };

    const data = await res.json();
    const done = data.results.map((r) => r.client_id);
    await remove(done);
    return {
        sent: data.results.filter((r) => r.outcome === 'applied').length,
        rejected: data.results.filter((r) => r.outcome === 'rejected'),
        pending: items.length - done.length,
        status: res.status,
    };
}

export default { add, all, remove, flush, uuid };
