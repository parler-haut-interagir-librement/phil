import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    adoptDraft,
    browserStorage,
    DONE_COOKIE,
    doneKeys,
    forgetDone,
    parseDraft,
    readDraft,
    removeDraft,
    storageKey,
    tellSent,
    writeDraft,
} from '../../assets/src/lib/storage.js';
import { FakeStorage } from './fakes.mjs';

const KEY = 'abcdefghijklmnopqrstuvwxyz012345';
const NOW = 1_800_000_000_000;

function stored(draft) {
    return JSON.stringify({ v: 1, version: 'v1', savedAt: NOW - 1000, revision: null, fields: { a: ['1'] }, ...draft });
}

const refusing = {
    getItem() {
        throw new Error('SecurityError');
    },
    setItem() {
        throw new Error('QuotaExceededError');
    },
    removeItem() {
        throw new Error('SecurityError');
    },
};

test('a draft is kept under a prefixed key', () => {
    assert.equal(storageKey(KEY), `phil-autosave:${KEY}`);
});

test('the storage of the page, or null when the browser refuses it', () => {
    const storage = new FakeStorage();
    assert.equal(browserStorage({ localStorage: storage }), storage);
    assert.equal(browserStorage({}), null);
    assert.equal(
        browserStorage({
            get localStorage() {
                throw new Error('SecurityError');
            },
        }),
        null,
    );
});

test('a stored draft is read back only when it is one', () => {
    assert.deepEqual(parseDraft(stored({ revision: 3 })), { version: 'v1', savedAt: NOW - 1000, expiresAt: null, revision: 3, fields: { a: ['1'] } });
    assert.equal(parseDraft(stored({ expiresAt: NOW }))?.expiresAt, NOW);

    for (const json of [
        'not json',
        'null',
        '"text"',
        stored({ v: 2 }),
        stored({ version: 7 }),
        stored({ savedAt: 'yesterday' }),
        stored({ savedAt: null }),
        stored({ expiresAt: 'tomorrow' }),
        stored({ revision: 0 }),
        stored({ revision: 1.5 }),
        stored({ revision: '1' }),
        stored({ fields: null }),
        stored({ fields: [] }),
        stored({ fields: 'a' }),
        stored({ fields: { a: '1' } }),
        stored({ fields: { a: [1] } }),
    ]) {
        assert.equal(parseDraft(json), null, json);
    }
});

test('a draft of another structure, expired, from the future or broken is removed when read', () => {
    const ttl = 3600;

    for (const [json, kept] of [
        [stored({}), true],
        [stored({ savedAt: NOW - ttl * 1000 }), true],
        [stored({ savedAt: NOW - ttl * 1000 - 1 }), false],
        [stored({ savedAt: NOW + 60000 }), true],
        [stored({ savedAt: NOW + 60001 }), false],
        [stored({ version: 'v0' }), false],
        [stored({ expiresAt: NOW }), true],
        [stored({ expiresAt: NOW - 1 }), false],
        ['broken', false],
    ]) {
        const storage = new FakeStorage({ [storageKey(KEY)]: json });
        const draft = readDraft(storage, KEY, 'v1', ttl, NOW);

        assert.equal(null !== draft, kept, json);
        assert.equal(storage.entries.has(storageKey(KEY)), kept, json);
    }

    assert.equal(readDraft(new FakeStorage(), KEY, 'v1', ttl, NOW), null);
    assert.equal(readDraft(null, KEY, 'v1', ttl, NOW), null);
    assert.equal(readDraft(refusing, KEY, 'v1', ttl, NOW), null);
});

test('a draft is written under its key, refused above the size, or when the browser refuses', () => {
    const storage = new FakeStorage();
    const draft = { version: 'v1', savedAt: NOW, revision: 2, fields: { a: ['é'] } };
    const json = JSON.stringify({ v: 1, ...draft, expiresAt: NOW + 60000 });
    const bytes = new TextEncoder().encode(json).length;

    assert.equal(writeDraft(storage, KEY, draft, bytes, 60), 'saved');
    assert.equal(storage.getItem(storageKey(KEY)), json);
    assert.equal(bytes, json.length + 1, 'counted in bytes, not characters');
    assert.equal(writeDraft(storage, KEY, { ...draft, fields: { a: ['éé'] } }, bytes, 60), 'tooLargeKept');
    assert.equal(storage.getItem(storageKey(KEY)), json, 'the older draft is kept');
    assert.equal(writeDraft(new FakeStorage(), KEY, draft, bytes - 1, 60), 'tooLarge');
    assert.equal(writeDraft(null, KEY, draft, bytes - 1, 60), 'tooLarge');
    assert.equal(writeDraft(refusing, KEY, draft, bytes - 1, 60), 'tooLarge');
    assert.equal(writeDraft(null, KEY, draft, bytes, 60), 'unavailable');
    assert.equal(writeDraft(refusing, KEY, draft, bytes, 60), 'unavailable');
});

test('removing never throws, and tells whether the draft can still be read', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: 'x' });
    assert.equal(removeDraft(storage, KEY), true);
    assert.equal(storage.entries.size, 0);
    assert.equal(removeDraft(null, KEY), true);
    assert.equal(removeDraft(refusing, KEY), true, 'a draft that cannot be read does not come back');

    const readOnly = new FakeStorage({ [storageKey(KEY)]: 'x' });
    readOnly.removeItem = () => {
        throw new Error('SecurityError');
    };
    assert.equal(removeDraft(readOnly, KEY), false);
});

test('the revision sent with a form is told for a minute, or taken back', () => {
    const secure = { cookie: '', location: { protocol: 'https:' } };
    tellSent(secure, KEY, 3);
    assert.equal(secure.cookie, `phil_forms_autosave_sent_${KEY}=3; path=/; max-age=60; samesite=lax; secure`);

    const plain = { cookie: '' };
    tellSent(plain, KEY, null);
    assert.equal(plain.cookie, `phil_forms_autosave_sent_${KEY}=; path=/; max-age=0; samesite=lax`);
});

test('the keys the server said were sent are read from the cookie', () => {
    const other = 'ABCDEFGHIJKLMNOP';

    assert.deepEqual(doneKeys(`a=b; ${DONE_COOKIE}=${KEY}.${other}.bad!.short; c=d`), [KEY, other]);
    assert.deepEqual(doneKeys(`${DONE_COOKIE}=${encodeURIComponent(`${KEY}.${other}`)}`), [KEY, other]);
    assert.deepEqual(doneKeys(`x${DONE_COOKIE}=${KEY}`), []);
    assert.deepEqual(doneKeys(`${DONE_COOKIE}=%E0%A4%A`), []);
    assert.deepEqual(doneKeys(''), []);
    assert.deepEqual(doneKeys(undefined), []);
});

test('the drafts of sent forms are forgotten, then the cookie', () => {
    const other = 'ABCDEFGHIJKLMNOP';
    const storage = new FakeStorage({ [storageKey(KEY)]: 'x', [storageKey(other)]: 'y', [storageKey('kept-kept-kept-k')]: 'z' });
    const doc = { cookie: `${DONE_COOKIE}=${KEY}.${other}` };

    assert.deepEqual(forgetDone(storage, doc), [KEY, other]);
    assert.deepEqual([...storage.entries.keys()], [storageKey('kept-kept-kept-k')]);
    assert.equal(doc.cookie, `${DONE_COOKIE}=; path=/; max-age=0; samesite=lax`);

    const untouched = { cookie: 'a=b' };
    assert.deepEqual(forgetDone(storage, untouched), []);
    assert.equal(untouched.cookie, 'a=b');
});

test('an older draft that could not be put back does not count as kept', () => {
    const large = { version: 'v1', savedAt: NOW, revision: null, fields: { a: ['x'.repeat(200)] } };
    const older = { v: 1, version: 'v1', savedAt: NOW - 61000, revision: null, fields: { a: ['x'] } };

    for (const [kept, result] of [
        [JSON.stringify({ ...older, savedAt: NOW - 60000 }), 'tooLargeKept'],
        [JSON.stringify(older), 'tooLarge'],
        [JSON.stringify({ ...older, savedAt: NOW, version: 'v0' }), 'tooLarge'],
        ['not a draft', 'tooLarge'],
    ]) {
        assert.equal(writeDraft(new FakeStorage({ [storageKey(KEY)]: kept }), KEY, large, 150, 60), result, kept);
    }
});

test('a draft kept under a replaced key moves under the current one', () => {
    const [first, second] = ['first-previous-key', 'second-previous-key'];
    const old = JSON.stringify({ v: 1, version: 'v1', savedAt: NOW, revision: 7, fields: { a: ['x'] } });
    const storage = new FakeStorage({ [storageKey(first)]: 'not a draft', [storageKey(second)]: old });
    const draft = { version: 'v1', savedAt: NOW, expiresAt: NOW + 60000, revision: null, fields: { a: ['x'] } };

    assert.deepEqual(adoptDraft(storage, KEY, [first, second], 'v1', 60, NOW), { draft, key: second, revision: 7 });
    assert.deepEqual([...storage.entries.keys()], [storageKey(KEY)]);
    assert.equal(adoptDraft(storage, KEY, [first, second], 'v1', 60, NOW), null);

    const full = new FakeStorage({ [storageKey(second)]: old });
    full.setItem = () => {
        throw new Error('QuotaExceededError');
    };
    assert.deepEqual(adoptDraft(full, KEY, [second], 'v1', 60, NOW)?.draft, draft);
    assert.equal(full.getItem(storageKey(second)), old, 'kept where it was');
});

test('a longer time to keep drafts does not bring an expired one back, a shorter one applies at once', () => {
    const storage = new FakeStorage();
    const draft = { version: 'v1', savedAt: NOW, revision: null, fields: { a: ['x'] } };

    writeDraft(storage, KEY, draft, 1000, 60);
    assert.equal(readDraft(storage, KEY, 'v1', 600, NOW + 60000)?.expiresAt, NOW + 60000);
    assert.equal(readDraft(storage, KEY, 'v1', 600, NOW + 60001), null);
    assert.equal(storage.entries.size, 0);

    writeDraft(storage, KEY, draft, 1000, 600);
    assert.equal(readDraft(storage, KEY, 'v1', 60, NOW + 60001), null);
});

test('a draft kept before drafts held their expiry receives it when read', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: stored({ savedAt: NOW }) });

    assert.equal(readDraft(storage, KEY, 'v1', 60, NOW + 1000)?.expiresAt, NOW + 60000);
    assert.equal(readDraft(storage, KEY, 'v1', 600, NOW + 60001), null);
});

test('a draft moved under the current key keeps its expiry', () => {
    const storage = new FakeStorage({ [storageKey('a-previous-key-1')]: stored({ savedAt: NOW, expiresAt: NOW + 5000 }) });

    adoptDraft(storage, KEY, ['a-previous-key-1'], 'v1', 600, NOW + 1000);
    assert.equal(JSON.parse(storage.getItem(storageKey(KEY))).expiresAt, NOW + 5000);
});

test('the name of a save without an answer is told after the revision held, 0 for none', () => {
    const doc = { cookie: '' };
    tellSent(doc, KEY, 3, 'name-of-the-save');
    assert.equal(doc.cookie, `phil_forms_autosave_sent_${KEY}=3.name-of-the-save; path=/; max-age=60; samesite=lax`);
    tellSent(doc, KEY, null, 'name-of-the-save');
    assert.equal(doc.cookie, `phil_forms_autosave_sent_${KEY}=0.name-of-the-save; path=/; max-age=60; samesite=lax`);
});
