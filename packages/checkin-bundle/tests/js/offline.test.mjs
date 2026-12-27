import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { test } from 'node:test';

import { apply } from '../../assets/src/lib/decide.js';
import { fingerprint, fromBase64Url, Journal, Manifest, randomId } from '../../assets/src/lib/offline.js';
import { IndexedStore, LocalStore, MemoryStore } from '../../assets/src/lib/store.js';
import { fakeIndexedDB, MemoryStorage } from './support/fake-indexeddb.mjs';

const key = Buffer.from('0123456789abcdef0123456789abcdef');
const print = createHmac('sha256', key).update('CODE-1').digest('hex');
const data = {
    format: 1,
    checkpoint: 'hall',
    device: 'd1',
    issuedAt: 1000,
    expiresAt: 2000,
    key: key.toString('base64url'),
    policy: { earlySeconds: 0, antiPassback: true },
    credentials: [[print, 'T-1', 'Élise', null, null, 1, 0, false, false]],
};

test('URL-safe base64 is read without padding', () => {
    assert.deepEqual(Array.from(fromBase64Url('-_8')), [251, 255]);
    assert.deepEqual(Array.from(fromBase64Url('AQ')), [1]);
    assert.deepEqual(Array.from(fromBase64Url('AQID')), [1, 2, 3]);
});

test('the fingerprint is the HMAC-SHA256 of the server', async () => {
    assert.equal(await fingerprint(new Uint8Array(key), 'CODE-1'), print);
    assert.equal(
        await fingerprint(new Uint8Array(key), 'Billet n° 7'),
        createHmac('sha256', key).update('Billet n° 7').digest('hex'),
    );
});

test('a random identifier is 32 hexadecimal digits', () => {
    assert.match(randomId(), /^[0-9a-f]{32}$/);
    assert.equal(randomId({ getRandomValues: (bytes) => bytes.fill(171) }), 'ab'.repeat(16));
});

test('a manifest finds its credentials by the fingerprint of their codes', async () => {
    const manifest = Manifest.parse(data);

    assert.deepEqual(await manifest.find('CODE-1'), {
        print,
        entry: {
            id: 'T-1',
            label: 'Élise',
            validFrom: null,
            validUntil: null,
            maxEntries: 1,
            entries: 0,
            inside: false,
            revoked: false,
            toVerify: false,
        },
    });
    assert.equal((await manifest.find('CODE-2')).entry, null);
    assert.deepEqual(manifest.policy, { earlySeconds: 0, antiPassback: true });
    assert.equal(manifest.isValid(1999), true);
    assert.equal(manifest.isValid(2000), false);
});

test('only a manifest of format 1 is read', () => {
    for (const bad of [
        null,
        'x',
        { ...data, format: 2 },
        { ...data, key: 3 },
        { ...data, expiresAt: '2000' },
        { ...data, credentials: {} },
        { ...data, credentials: [['nothex']] },
        { ...data, key: '%%%' },
    ]) {
        assert.equal(Manifest.parse(bad), null);
    }

    assert.deepEqual(Manifest.parse({ ...data, policy: undefined }).policy, {});
});

/** Adds a scan to a journal as the desk does, with the entry it changes. */
const push = (journal, scan) => Manifest.parse(data).record(print, { id: 'T-1' }, scan, journal.store);

test('a manifest is kept once and the attendance the device changes is kept apart', async () => {
    const store = new MemoryStore();
    const manifest = Manifest.parse(data);
    assert.equal(await manifest.save(store, apply), true);
    assert.deepEqual(await store.get('phil-checkin:hall:manifest'), data);

    const { entry } = await manifest.find('CODE-1');
    assert.equal(await manifest.update(print, { ...entry, entries: 1, inside: true }, store), true);
    assert.deepEqual(await store.get('phil-checkin:hall:manifest'), data, 'the manifest itself is not written again');
    assert.equal((await manifest.find('CODE-1')).entry.inside, true);

    const loaded = await Manifest.load(store, 'hall');
    assert.equal((await loaded.find('CODE-1')).entry.inside, true);
    assert.equal(loaded.checkpoint, 'hall');
    assert.equal(await Manifest.load(store, 'stage'), null);
    assert.equal(await Manifest.load(new LocalStore(new MemoryStorage(true)), 'hall'), null);
    assert.equal(await manifest.save(new LocalStore(new MemoryStorage(true)), apply), false);
});

test('a change kept in memory only needs no store', async () => {
    const manifest = Manifest.parse(data);

    assert.equal(await manifest.update(print, { id: 'T-1', entries: 3 }), true);
    assert.deepEqual(manifest.entry(print), { id: 'T-1', entries: 3 });
    assert.equal(manifest.entry('nothing'), null);
});

test('a fresh manifest forgets the changes of the one before, but those of credentials looked up', async () => {
    const store = new MemoryStore();
    const old = Manifest.parse(data);
    await old.save(store, apply);
    await old.update(print, { ...old.entry(print), entries: 1, inside: true }, store);
    await old.update('id:S-1', { id: 'S-1', entries: 1, inside: true }, store);

    const fresh = Manifest.parse({ ...data, issuedAt: 1500 });
    await fresh.save(store, apply);

    assert.deepEqual(await store.get('phil-checkin:hall:changes'), { 'id:S-1': { id: 'S-1', entries: 1, inside: true } });
    assert.equal(fresh.entry(print).inside, false);
    assert.equal(fresh.entry('id:S-1').inside, true);
    assert.equal((await Manifest.load(store, 'hall')).entry('id:S-1').entries, 1);
});

test('the scans of the journal are applied again to a fresh manifest', () => {
    const manifest = Manifest.parse({
        ...data,
        credentials: [...data.credentials, ['ab'.repeat(32), 'T-2', null, null, null, null, 0, false, false]],
    });
    const applied = [];
    const count = (entry, outcome) => {
        applied.push([entry.id, outcome]);

        return { ...entry, entries: entry.entries + 1 };
    };

    const changed = manifest.replay(
        [
            { credential: 'T-1', outcome: 'admitted' },
            { credential: 'T-9', outcome: 'admitted' },
            { credential: 'T-2', outcome: 'expired' },
            null,
        ],
        count,
    );
    manifest.replay([{ credential: 'T-1', outcome: 'checked_out' }], count);

    assert.deepEqual(applied, [
        ['T-1', 'admitted'],
        ['T-2', 'expired'],
        ['T-1', 'checked_out'],
    ]);
    assert.deepEqual(Object.keys(changed), [print, 'ab'.repeat(32)]);
    assert.equal(manifest.entry(print).entries, 2);
});

test('a scan and the entry it changes are kept together or not at all, in each store', async () => {
    for (const refused of [':journal', ':changes']) {
        const refuse = (name) => name.endsWith(refused);

        for (const [store, allow] of [
            await (async () => {
                const indexedDB = fakeIndexedDB({ refuseWrites: refuse });

                return [await IndexedStore.open(indexedDB), () => (indexedDB.refuseWrites = false)];
            })(),
            (() => {
                const storage = new MemoryStorage(refuse);

                return [new LocalStore(storage), () => (storage.refuse = false)];
            })(),
        ]) {
            const manifest = Manifest.parse(data);
            const entry = { ...manifest.entry(print), entries: 1, inside: true };

            assert.equal(await manifest.record(print, entry, { id: 'a' }, store), false, `${store.kind} ${refused}`);
            assert.equal(manifest.entry(print).inside, true, 'the open page still remembers the holder');
            assert.equal(await store.get('phil-checkin:hall:changes'), null, `${store.kind} ${refused}`);
            assert.deepEqual(await new Journal(store, 'hall').all(), [], `${store.kind} ${refused}`);

            allow();
            assert.equal(await manifest.record(print, entry, { id: 'b' }, store), true);
            assert.equal((await store.get('phil-checkin:hall:changes'))[print].inside, true);
            assert.deepEqual(await new Journal(store, 'hall').all(), [{ id: 'b' }]);
        }
    }
});

test('a fresh manifest is written with the attendance of the journal, or the one before stays whole', async () => {
    const indexedDB = fakeIndexedDB();
    const store = await IndexedStore.open(indexedDB);
    const old = Manifest.parse(data);
    await old.save(store, apply);
    const scan = { id: 'a', credential: 'T-1', outcome: 'admitted' };
    await old.record(print, apply(old.entry(print), 'admitted'), scan, store);
    const looked = { id: 'S-1', entries: 1, inside: true };
    await old.record('id:S-1', looked, { id: 'b', credential: 'S-1', outcome: 'admitted' }, store);

    for (const refused of [':manifest', ':changes']) {
        indexedDB.refuseWrites = (name) => name.endsWith(refused);
        const refusedOne = Manifest.parse({ ...data, issuedAt: 1500 });
        assert.equal(await refusedOne.save(store, apply), false, refused);
        assert.equal(refusedOne.entry(print).entries, 1, 'the page still counts the journal');
        const kept = await Manifest.load(store, 'hall');
        assert.equal(kept.data.issuedAt, 1000, refused);
        assert.equal(kept.entry(print).inside, true, refused);
    }

    indexedDB.refuseWrites = false;
    assert.equal(await Manifest.parse({ ...data, issuedAt: 1500 }).save(store, apply), true);
    const loaded = await Manifest.load(store, 'hall');
    assert.equal(loaded.data.issuedAt, 1500);
    assert.equal(loaded.entry(print).entries, 1);
    assert.equal(loaded.entry(print).inside, true);
    assert.equal(loaded.entry('id:S-1').entries, 1, 'a credential looked up already counts its scans');
    assert.equal((await new Journal(store, 'hall').all()).length, 2);
});

test('a manifest whose store can no longer be written still counts the journal', async () => {
    const store = new MemoryStore();
    await store.set('phil-checkin:hall:journal', [{ id: 'a', credential: 'T-1', outcome: 'admitted' }]);
    store.updateAll = async () => false;
    const manifest = Manifest.parse(data);

    assert.equal(await manifest.save(store, apply), false);
    assert.equal(manifest.entry(print).entries, 1);
});

test('the journal keeps the scans until the server names them', async () => {
    const journal = new Journal(new MemoryStore(), 'hall');

    assert.deepEqual(await journal.all(), []);
    await push(journal, { id: 'a' });
    await push(journal, { id: 'b' });
    await push(journal, { id: 'c' });
    assert.deepEqual(await journal.all(), [{ id: 'a' }, { id: 'b' }, { id: 'c' }]);
    assert.deepEqual(await journal.forget(['a', 'c', 'z']), [{ id: 'a' }, { id: 'c' }], 'the scans that left it');
    assert.deepEqual(await journal.all(), [{ id: 'b' }]);
});

test('a journal holding garbage starts again empty', async () => {
    const store = new MemoryStore();
    await store.set('phil-checkin:hall:journal', 'garbage');
    const journal = new Journal(store, 'hall');

    assert.deepEqual(await journal.all(), []);
    await journal.forget(['a']);
    assert.deepEqual(await journal.all(), []);
    await store.set('phil-checkin:hall:journal', 'garbage');
    await push(journal, { id: 'a' });
    assert.deepEqual(await journal.all(), [{ id: 'a' }]);
});

test('a journal on a store that refuses loses its scans and throws nothing', async () => {
    const journal = new Journal(new LocalStore(new MemoryStorage(true)), 'hall');

    assert.equal(await push(journal, { id: 'a' }), false);
    assert.deepEqual(await journal.all(), []);
    assert.deepEqual(await journal.forget(['a']), []);
});

for (const [name, open] of [
    ['memory', () => new MemoryStore()],
    ['localStorage', () => new LocalStore(new MemoryStorage())],
]) {
    test(`two changes of the journal started together are both kept, in ${name}`, async () => {
        const journal = new Journal(open(), 'hall');

        await Promise.all([push(journal, { id: 'a' }), push(journal, { id: 'b' })]);
        assert.deepEqual(await journal.all(), [{ id: 'a' }, { id: 'b' }]);

        await Promise.all([push(journal, { id: 'c' }), journal.forget(['a'])]);
        assert.deepEqual(await journal.all(), [{ id: 'b' }, { id: 'c' }]);

        await Promise.all([journal.forget(['b']), push(journal, { id: 'd' })]);
        assert.deepEqual(await journal.all(), [{ id: 'c' }, { id: 'd' }]);
    });
}

test('a presence to verify is read from the manifest and from the answer of the server', async () => {
    const [credential] = data.credentials;
    const manifest = Manifest.parse({ ...data, credentials: [[...credential, true]] });

    assert.equal(manifest.entry(print).toVerify, true);
    await manifest.remember('T-1', { entries: 1, inside: true, toVerify: false });
    assert.equal(manifest.entry(print).toVerify, false);
    await manifest.remember('T-1', { entries: 1, inside: false, toVerify: true });
    assert.equal(manifest.entry(print).toVerify, true);
    await manifest.remember('T-1', { entries: 1, inside: false });
    assert.equal(manifest.entry(print).toVerify, false);
});

test('the attendance answered online is remembered for a credential the manifest holds', async () => {
    const store = new MemoryStore();
    const manifest = Manifest.parse(data);

    assert.equal(await manifest.remember('T-1', { entries: 2, inside: true }, store), true);
    assert.deepEqual([manifest.entry(print).entries, manifest.entry(print).inside, manifest.entry(print).label], [2, true, 'Élise']);
    assert.equal((await store.get('phil-checkin:hall:changes'))[print].entries, 2);
    assert.equal(await manifest.remember('T-9', { entries: 1, inside: true }, store), false);
    assert.equal(await manifest.remember('T-1', { entries: '1', inside: true }), false);
    assert.equal(await manifest.remember('T-1', { entries: 1, inside: 'yes' }), false);
    assert.equal(await manifest.remember('T-1', undefined), false);
    assert.equal(manifest.entry(print).entries, 2);
});
