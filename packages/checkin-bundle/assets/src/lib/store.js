// Where a device keeps what it needs offline. IndexedDB first: a manifest of 100 000 credentials weighs megabytes,
// more than the few the browser grants `localStorage`, and a scan recorded there is written in one transaction even
// with two tabs open on the same checkpoint. When IndexedDB is missing or refuses to open — some private windows,
// blocked site data —, `localStorage`; and when that refuses too, the memory of the page, lost on reload.
//
// Every store answers the same promises: `get(key)` the value or null, `set(key, value)` and `update(key, change)`
// true when the value is kept, `updateAll(keys, change)` true when every value is, `remove(key)`. None throws: a store
// that refuses only loses what it was given. `update` and `updateAll` read and write without yielding in between, so
// that two changes started together are both kept; `updateAll` keeps all its values or none.
//
// What a device kept in `localStorage` before IndexedDB opened for it — a browser that refused it then, or an older
// copy of the controller — moves to IndexedDB the first time it opens: a journal not yet sent is joined to the one in
// IndexedDB, scan by scan, and anything else is kept unless IndexedDB already holds a newer value.

const DATABASE = 'phil-checkin';
const VERSION = 1;
const STORE = 'values';
const PREFIX = 'phil-checkin:';
const JOURNAL = ':journal';

/** The memory of the page. */
export class MemoryStore {
    constructor() {
        this.kind = 'memory';
        this.values = new Map();
    }

    async get(key) {
        return this.values.has(key) ? structuredClone(this.values.get(key)) : null;
    }

    async set(key, value) {
        this.values.set(key, structuredClone(value));

        return true;
    }

    async update(key, change) {
        return this.updateAll([key], ([value]) => [change(value)]);
    }

    async updateAll(keys, change) {
        const values = change(keys.map((key) => structuredClone(this.values.get(key) ?? null)));
        keys.forEach((key, index) => {
            this.values.set(key, structuredClone(values[index]));
        });

        return true;
    }

    async remove(key) {
        this.values.delete(key);
    }
}

/** The value of a JSON text; null for a missing one or one that is not JSON. */
function parse(text) {
    try {
        return JSON.parse(text ?? 'null');
    } catch {
        return null;
    }
}

/**
 * `localStorage`, values written as JSON. Browsers run tabs in parallel on the same storage: given the `LockManager` of
 * the page, a change is made under a lock the tabs share. Without one — an insecure context —, only the changes of one
 * tab are safe from each other.
 */
export class LocalStore {
    constructor(storage, locks = null) {
        this.kind = 'local';
        this.storage = storage;
        this.locks = locks;
    }

    async get(key) {
        try {
            return parse(this.storage.getItem(key));
        } catch {
            return null;
        }
    }

    async set(key, value) {
        try {
            this.storage.setItem(key, JSON.stringify(value));

            return true;
        } catch {
            return false;
        }
    }

    async update(key, change) {
        return this.updateAll([key], ([value]) => [change(value)]);
    }

    async updateAll(keys, change) {
        const step = () => {
            const written = [];

            try {
                // A read that throws must not pass for a missing value: the change would overwrite what is there.
                const texts = keys.map((key) => this.storage.getItem(key));
                const values = change(texts.map(parse));

                keys.forEach((key, index) => {
                    this.storage.setItem(key, JSON.stringify(values[index]));
                    written.push([key, texts[index]]);
                });

                return true;
            } catch {
                this.restore(written);

                return false;
            }
        };

        // Locks taken in one order whatever the caller's, so that two tabs never wait for each other.
        return [...keys].sort().reduceRight((next, key) => () => this.exclusively(key, next), step)();
    }

    /** Puts back the texts of the keys already written when a later one is refused. */
    restore(written) {
        for (const [key, text] of written) {
            try {
                if (null === text) {
                    this.storage.removeItem(key);
                } else {
                    this.storage.setItem(key, text);
                }
            } catch {
                // The storage refuses this one too: the others are still put back.
            }
        }
    }

    async remove(key) {
        try {
            this.storage.removeItem(key);
        } catch {
            // Nothing to lose.
        }
    }

    /** Removes a value that is still the text given; false when another tab changed it, or when it cannot be read. */
    async removeUnchanged(key, text) {
        return this.exclusively(key, () => {
            try {
                if (text !== this.storage.getItem(key)) {
                    return false;
                }

                this.storage.removeItem(key);

                return true;
            } catch {
                return false;
            }
        });
    }

    /** Runs a step under the lock of a key, or without it when the browser grants none. */
    async exclusively(key, step) {
        try {
            return await this.locks.request(key, step);
        } catch {
            return step();
        }
    }
}

/** One object store of an IndexedDB database, values kept as structured clones. */
export class IndexedStore {
    constructor(database) {
        this.kind = 'indexeddb';
        this.database = database;
    }

    /** The store of the database, created at its first opening; null when IndexedDB is missing or refuses. */
    static open(indexedDB, name = DATABASE) {
        return new Promise((resolve) => {
            try {
                const request = indexedDB.open(name, VERSION);
                request.onupgradeneeded = () => request.result.createObjectStore(STORE);
                request.onsuccess = () => resolve(new IndexedStore(request.result));
                request.onerror = () => resolve(null);
                request.onblocked = () => resolve(null);
            } catch {
                resolve(null);
            }
        });
    }

    async get(key) {
        return this.transaction(
            'readonly',
            (store, done) => {
                const request = store.get(key);
                request.onsuccess = () => done(request.result ?? null);
            },
            null,
        );
    }

    async set(key, value) {
        return this.transaction(
            'readwrite',
            (store, done) => {
                store.put(value, key);
                done(true);
            },
            false,
        );
    }

    async update(key, change) {
        return this.updateAll([key], ([value]) => [change(value)]);
    }

    /** Reads, changes and writes values in one transaction, so that two tabs never lose each other's change. */
    async updateAll(keys, change) {
        return this.transaction(
            'readwrite',
            (store, done) => {
                const requests = keys.map((key) => store.get(key));
                // The requests of a transaction are answered in order: at the last one, every value is there.
                requests.at(-1).onsuccess = () => {
                    const values = change(requests.map((request) => request.result ?? null));
                    keys.forEach((key, index) => {
                        store.put(values[index], key);
                    });
                    done(true);
                };
            },
            false,
        );
    }

    async remove(key) {
        await this.transaction(
            'readwrite',
            (store, done) => {
                store.delete(key);
                done(true);
            },
            false,
        );
    }

    /**
     * Runs a step in a transaction; its answer once the transaction completes, `failed` when it aborts or throws —
     * a full quota among others.
     */
    transaction(mode, step, failed) {
        return new Promise((resolve) => {
            let answer = failed;

            try {
                const transaction = this.database.transaction(STORE, mode);
                transaction.oncomplete = () => resolve(answer);
                transaction.onerror = () => resolve(failed);
                transaction.onabort = () => resolve(failed);
                step(transaction.objectStore(STORE), (value) => {
                    answer = value;
                });
            } catch {
                resolve(failed);
            }
        });
    }
}

/** The keys of the controller in a `localStorage`; none when it refuses to list them. */
function keysOf(storage) {
    try {
        return Array.from({ length: storage.length }, (_, index) => storage.key(index)).filter(
            (key) => 'string' === typeof key && key.startsWith(PREFIX),
        );
    } catch {
        return [];
    }
}

/**
 * The value IndexedDB keeps when a value of `localStorage` joins it; `copied` is the text already moved, which a newer
 * one replaces.
 */
function join(key, current, moved, copied) {
    if (!key.endsWith(JOURNAL)) {
        return null === current || JSON.stringify(current) === copied ? moved : current;
    }

    const scans = Array.isArray(current) ? current : [];
    const known = new Set(scans.map((scan) => scan?.id));

    // The scans of `localStorage` were decided before those of IndexedDB: the journal stays oldest first.
    return [...(Array.isArray(moved) ? moved : []).filter((scan) => !known.has(scan?.id)), ...scans];
}

/** Moves one value; whether IndexedDB keeps it. */
async function move(indexed, local, key) {
    let copied = null;

    // Another tab still on `localStorage` may write while IndexedDB copies: what it wrote is joined in turn.
    for (;;) {
        let text;

        try {
            text = local.storage.getItem(key);
        } catch {
            return null !== copied;
        }

        // Read again and unchanged: the browser refuses to remove it, and the next opening joins it without a double.
        if (null === text || text === copied) {
            return null !== copied;
        }

        const value = parse(text);

        if (null === value) {
            await local.removeUnchanged(key, text);

            return null !== copied;
        }

        const previous = copied;

        if (!(await indexed.update(key, (current) => join(key, current, value, previous)))) {
            return null !== copied;
        }

        copied = text;

        if (await local.removeUnchanged(key, text)) {
            return true;
        }
    }
}

/**
 * Moves the values of the controller kept in a `localStorage` to an IndexedDB store, each removed from `localStorage`
 * once IndexedDB keeps it as it is; a value that is not JSON is dropped, one that cannot be read stays. The number of
 * values moved.
 */
export async function migrate(indexed, storage, locks = null) {
    const local = new LocalStore(storage, locks);
    let moved = 0;

    for (const key of keysOf(storage)) {
        moved += (await move(indexed, local, key)) ? 1 : 0;
    }

    return moved;
}

/** The best store the window offers: IndexedDB, then `localStorage`, then the memory of the page. */
export async function openStore(window) {
    let indexedDB = null;
    let storage = null;
    const locks = window?.navigator?.locks ?? null;

    try {
        indexedDB = window?.indexedDB ?? null;
    } catch {
        indexedDB = null;
    }

    const indexed = null === indexedDB ? null : await IndexedStore.open(indexedDB);

    try {
        storage = window?.localStorage ?? null;
        storage?.getItem(DATABASE);
    } catch {
        storage = null;
    }

    if (null !== indexed) {
        if (null !== storage) {
            await migrate(indexed, storage, locks);
        }

        return indexed;
    }

    return null === storage ? new MemoryStore() : new LocalStore(storage, locks);
}
