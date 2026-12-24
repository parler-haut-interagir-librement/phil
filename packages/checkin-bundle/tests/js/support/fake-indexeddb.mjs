// The part of IndexedDB the store uses, in memory: one database of one object store, requests answered in a
// microtask and transactions completed once their requests are, writes refused on demand as a full quota refuses them:
// `refuseWrites` is true or tells, by key, which ones, and may change on what is returned. A transaction refused leaves
// nothing of what it wrote.
export function fakeIndexedDB({ refuseOpen = false, throwOnOpen = false, refuseWrites = false } = {}) {
    const values = new Map();
    const stores = new Set();
    const opened = [];

    const fake = { refuseWrites };

    const database = {
        createObjectStore(name) {
            stores.add(name);
        },
        transaction(name, mode) {
            if (!stores.has(name)) {
                throw new Error(`No object store ${name}.`);
            }

            const transaction = {};
            let failed = false;
            const undo = [];
            const finish = () =>
                setTimeout(() => (failed ? transaction.onabort?.() : transaction.oncomplete?.()), 0);
            const write = (key, change) => {
                if ('readwrite' !== mode) {
                    throw new Error('A read-only transaction writes nothing.');
                }

                if (true === fake.refuseWrites || (fake.refuseWrites && fake.refuseWrites(key))) {
                    failed = true;
                    undo.splice(0)
                        .reverse()
                        .forEach(([kept, value]) =>
                            undefined === value ? values.delete(kept) : values.set(kept, value),
                        );
                }

                if (!failed) {
                    undo.push([key, values.get(key)]);
                    change();
                }
            };

            transaction.objectStore = () => ({
                get(key) {
                    const request = {};
                    queueMicrotask(() => {
                        request.result = values.has(key) ? structuredClone(values.get(key)) : undefined;
                        request.onsuccess?.();
                    });

                    return request;
                },
                put(value, key) {
                    write(key, () => values.set(key, structuredClone(value)));
                },
                delete(key) {
                    write(key, () => values.delete(key));
                },
            });
            finish();

            return transaction;
        },
    };

    return Object.assign(fake, {
        values,
        opened,
        open(name, version) {
            if (throwOnOpen) {
                throw new Error('SecurityError');
            }

            opened.push([name, version]);
            const request = {};
            queueMicrotask(() => {
                if (refuseOpen) {
                    request.onerror?.();

                    return;
                }

                request.result = database;

                if (0 === stores.size) {
                    request.onupgradeneeded?.();
                }

                request.onsuccess?.();
            });

            return request;
        },
    });
}

/** `localStorage` in memory, or one that refuses everything, or the writes of the keys a function tells. */
export class MemoryStorage {
    constructor(refuse = false) {
        this.items = new Map();
        this.refuse = refuse;
    }

    getItem(key) {
        if (true === this.refuse) {
            throw new Error('denied');
        }

        return this.items.has(key) ? this.items.get(key) : null;
    }

    setItem(key, value) {
        if (true === this.refuse || (this.refuse && this.refuse(key))) {
            throw new Error('denied');
        }

        this.items.set(key, String(value));
    }

    removeItem(key) {
        if (true === this.refuse) {
            throw new Error('denied');
        }

        this.items.delete(key);
    }

    get length() {
        if (true === this.refuse) {
            throw new Error('denied');
        }

        return this.items.size;
    }

    key(index) {
        return [...this.items.keys()][index] ?? null;
    }
}
