// A small promise wrapper around IndexedDB: everything the till needs to sell offline lives here.
const NAME = 'pos-till';
const VERSION = 1;
const STORES = {
    kv: { keyPath: 'key' },                         // token, settings, cursors, series counters
    categories: { keyPath: 'id' },
    tax_rates: { keyPath: 'id' },
    products: { keyPath: 'id' },
    variants: { keyPath: 'id' },
    barcodes: { keyPath: 'barcode' },
    store_prices: { keyPath: 'variant_id' },
    stock: { keyPath: 'variant_id' },
    customers: { keyPath: 'id' },
    staff: { keyPath: 'id' },
    sales: { keyPath: 'id' },                        // made here: kept to reprint and return
    returns: { keyPath: 'id' },
    shifts: { keyPath: 'id' },
    held: { keyPath: 'id' },                         // parked carts (never leave the device)
    outbox: { keyPath: 'seq', autoIncrement: true }, // records not yet confirmed by the server
};

let dbPromise;
function open() {
    dbPromise ??= new Promise((resolve, reject) => {
        const req = indexedDB.open(NAME, VERSION);
        req.onupgradeneeded = () => {
            for (const [name, opts] of Object.entries(STORES)) {
                if (!req.result.objectStoreNames.contains(name)) req.result.createObjectStore(name, opts);
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
    return dbPromise;
}

function done(tx) {
    return new Promise((resolve, reject) => {
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error);
    });
}

function request(req) {
    return new Promise((resolve, reject) => {
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

export const db = {
    async get(store, key) {
        const tx = (await open()).transaction(store);
        return request(tx.objectStore(store).get(key));
    },
    async all(store) {
        const tx = (await open()).transaction(store);
        return request(tx.objectStore(store).getAll());
    },
    async put(store, value) {
        const tx = (await open()).transaction(store, 'readwrite');
        const key = await request(tx.objectStore(store).put(value));
        await done(tx);
        return key;
    },
    async del(store, key) {
        const tx = (await open()).transaction(store, 'readwrite');
        tx.objectStore(store).delete(key);
        await done(tx);
    },
    /** Upsert many rows; rows with deleted_at are removed instead. */
    async merge(store, rows) {
        if (!rows?.length) return;
        const keyPath = STORES[store].keyPath;
        const tx = (await open()).transaction(store, 'readwrite');
        const os = tx.objectStore(store);
        for (const row of rows) {
            if (row.deleted_at) os.delete(row[keyPath]);
            else os.put(row);
        }
        await done(tx);
    },
    async replace(store, rows) {
        const tx = (await open()).transaction(store, 'readwrite');
        const os = tx.objectStore(store);
        os.clear();
        for (const row of rows) os.put(row);
        await done(tx);
    },
    /** Several writes that must all happen or none (a sale, its stock and its outbox entry). */
    async atomic(stores, fn) {
        const tx = (await open()).transaction(stores, 'readwrite');
        const handles = Object.fromEntries(stores.map((s) => [s, tx.objectStore(s)]));
        await fn(handles);
        await done(tx);
    },
    async kv(key, value) {
        if (value === undefined) return (await this.get('kv', key))?.value;
        return this.put('kv', { key, value });
    },
    async wipe() {
        const database = await open();
        const tx = database.transaction(Object.keys(STORES), 'readwrite');
        for (const name of Object.keys(STORES)) tx.objectStore(name).clear();
        await done(tx);
    },
};
