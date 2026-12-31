// The drafts in the browser's local storage, each under `phil-autosave:<key>`, as JSON: `{v, version, savedAt,
// expiresAt, revision, fields}`. The expiry is the one of the day of the save: a longer `ttl` since does not bring a
// draft back. Every access is guarded: a private window, blocked storage or a full quota leaves the form
// working, only without a draft. A draft of another structure, expired, or not one at all is removed when read.

export const PREFIX = 'phil-autosave:';

/** The cookie the server sets with the keys of the forms sent and valid, separated by dots. */
export const DONE_COOKIE = 'phil_forms_autosave_done';

/** The start of the name of the cookie that tells the server which revision of a draft leaves with its form. */
export const SENT_COOKIE = 'phil_forms_autosave_sent_';

/** The characters and lengths of a key, as the server derives them. */
export const KEY = /^[A-Za-z0-9_-]{16,64}$/;

/** How far in the future a draft's time may be, for a clock that moved: one minute. */
const SKEW = 60000;

export function storageKey(key) {
    return PREFIX + key;
}

/** The local storage of the page, or null when the browser refuses it. */
export function browserStorage(scope = globalThis) {
    try {
        return scope.localStorage ?? null;
    } catch {
        return null;
    }
}

/** A draft from its JSON, or null when the text is not one. */
export function parseDraft(json) {
    let draft;

    try {
        draft = JSON.parse(json);
    } catch {
        return null;
    }

    if (
        null === draft ||
        'object' !== typeof draft ||
        1 !== draft.v ||
        'string' !== typeof draft.version ||
        !Number.isFinite(draft.savedAt) ||
        !Number.isFinite(draft.expiresAt ?? 0) ||
        !(null === draft.revision || (Number.isInteger(draft.revision) && draft.revision > 0)) ||
        !isFields(draft.fields)
    ) {
        return null;
    }

    return {
        version: draft.version,
        savedAt: draft.savedAt,
        expiresAt: draft.expiresAt ?? null,
        revision: draft.revision,
        fields: draft.fields,
    };
}

/** Whether a value is a set of fields: an object of lists of texts. */
export function isFields(fields) {
    return (
        null !== fields &&
        'object' === typeof fields &&
        !Array.isArray(fields) &&
        Object.values(fields).every(
            (values) => Array.isArray(values) && values.every((value) => 'string' === typeof value),
        )
    );
}

/** When a draft expires: at the time written with it, or sooner when `ttl` is shorter since. */
function expiry({ savedAt, expiresAt }, ttl) {
    return Math.min(expiresAt ?? Infinity, savedAt + ttl * 1000);
}

/** Whether a draft can still be put back: one of this structure, neither expired nor dated in the future. */
function usable(draft, version, ttl, now) {
    return null !== draft && draft.version === version && now <= expiry(draft, ttl) && draft.savedAt <= now + SKEW;
}

/**
 * The draft kept under a key for this structure, saved less than `ttl` seconds before `now`; null otherwise, the
 * draft found then removed. A draft kept before drafts held their expiry receives it.
 */
export function readDraft(storage, key, version, ttl, now) {
    let json = null;

    try {
        json = storage?.getItem(storageKey(key)) ?? null;
    } catch {
        return null;
    }

    if (null === json) {
        return null;
    }

    const draft = parseDraft(json);

    if (!usable(draft, version, ttl, now)) {
        removeDraft(storage, key);

        return null;
    }

    if (null === draft.expiresAt) {
        draft.expiresAt = expiry(draft, ttl);
        writeDraft(storage, key, draft, Infinity, ttl);
    }

    return draft;
}

/**
 * Keeps a draft: `saved`; above `maxBytes` once encoded, `tooLargeKept` when an older draft stays in its place and can
 * still be put back, `tooLarge` otherwise; `unavailable` when the browser refuses.
 */
export function writeDraft(storage, key, draft, maxBytes, ttl) {
    const json = JSON.stringify({ v: 1, ...draft, expiresAt: expiry(draft, ttl) });

    if (new TextEncoder().encode(json).length > maxBytes) {
        return hasUsableDraft(storage, key, draft, ttl) ? 'tooLargeKept' : 'tooLarge';
    }

    try {
        if (null === storage) {
            return 'unavailable';
        }

        storage.setItem(storageKey(key), json);
    } catch {
        return 'unavailable';
    }

    return 'saved';
}

function hasUsableDraft(storage, key, { version, savedAt }, ttl) {
    try {
        return usable(parseDraft(storage?.getItem(storageKey(key)) ?? null), version, ttl, savedAt);
    } catch {
        return false;
    }
}

/**
 * The first draft kept under the keys a replaced secret gave the form, moved under its current key, with the key it was
 * under and the revision it held there; null when there is none. A browser that refuses the move keeps the old draft.
 */
export function adoptDraft(storage, key, previousKeys, version, ttl, now) {
    for (const previous of previousKeys) {
        const found = readDraft(storage, previous, version, ttl, now);

        if (null !== found) {
            const draft = { ...found, revision: null };

            if ('saved' === writeDraft(storage, key, draft, Infinity, ttl)) {
                for (const old of previousKeys) {
                    removeDraft(storage, old);
                }
            }

            return { draft, key: previous, revision: found.revision };
        }
    }

    return null;
}

function hasDraft(storage, key) {
    try {
        return null !== (storage?.getItem(storageKey(key)) ?? null);
    } catch {
        return false;
    }
}

/** Removes a draft; whether none can be read any more. */
export function removeDraft(storage, key) {
    try {
        storage?.removeItem(storageKey(key));
    } catch {
        // A browser may refuse the removal and still give the draft back: what can be read decides.
    }

    return !hasDraft(storage, key);
}

/**
 * Tells the server, for a minute, the revision that leaves with a form, 0 for none, and the name of the save the page has
 * no answer to, if any; without either, that the page holds no draft of the server.
 */
export function tellSent(doc, key, revision, save = null) {
    const secure = 'https:' === doc.location?.protocol ? '; secure' : '';
    const sent = null === save ? revision : `${revision ?? 0}.${save}`;
    const value = null === sent ? '; path=/; max-age=0' : `${sent}; path=/; max-age=60`;
    doc.cookie = `${SENT_COOKIE}${key}=${value}; samesite=lax${secure}`;
}

/** The keys a cookie string lists as done. */
export function doneKeys(cookies) {
    const pair = String(cookies ?? '')
        .split(';')
        .map((part) => part.trim())
        .find((part) => part.startsWith(`${DONE_COOKIE}=`));

    if (undefined === pair) {
        return [];
    }

    let value = '';

    try {
        value = decodeURIComponent(pair.slice(DONE_COOKIE.length + 1));
    } catch {
        return [];
    }

    return value.split('.').filter((key) => KEY.test(key));
}

/** Removes the drafts of the forms the server said were sent, then the cookie that said so; the keys forgotten. */
export function forgetDone(storage, doc) {
    const keys = doneKeys(doc.cookie);

    if (0 === keys.length) {
        return keys;
    }

    for (const key of keys) {
        removeDraft(storage, key);
    }

    doc.cookie = `${DONE_COOKIE}=; path=/; max-age=0; samesite=lax`;

    return keys;
}
