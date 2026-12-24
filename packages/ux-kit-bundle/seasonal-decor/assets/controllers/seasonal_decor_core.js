// The core of SeasonalDecor, without Stimulus or the DOM: how long a decor moves, the keys of the secret code, the eggs of
// the hunt.

/** The shortest and the longest a decor moves, in milliseconds, whatever `duration` asks. */
export const SHORTEST = 2000;
export const LONGEST = 15000;

/** A duration in milliseconds, kept between `SHORTEST` and `LONGEST`; `LONGEST` when it is no number. */
export function bounded(duration) {
    const milliseconds = Number(duration);

    return Number.isFinite(milliseconds) ? Math.min(LONGEST, Math.max(SHORTEST, Math.round(milliseconds))) : LONGEST;
}

/**
 * The keys of a secret code, from a list separated by spaces: a single character in lower case, so that a code is
 * typed with or without the shift key, a named key as it is.
 */
export function sequence(code) {
    return String(code ?? '')
        .split(/\s+/)
        .filter((key) => '' !== key)
        .map(normal);
}

/** A key as `sequence` keeps it. */
export function normal(key) {
    const text = String(key ?? '');

    return 1 === [...text].length ? text.toLowerCase() : text;
}

/**
 * For each length of a code typed so far, the longest part of it that is also its start, so that a key that breaks
 * the code keeps what may still begin it: "up up up down…" still types "up up down…".
 */
export function fallbacks(keys) {
    const table = new Array(keys.length).fill(0);
    let length = 0;

    for (let index = 1; index < keys.length; index++) {
        while (length > 0 && keys[index] !== keys[length]) {
            length = table[length - 1];
        }

        if (keys[index] === keys[length]) {
            length++;
        }

        table[index] = length;
    }

    return table;
}

/** How much of a code is typed after one more key, from how much was before; its length when it is all typed. */
export function progress(keys, table, typed, key) {
    let length = typed >= keys.length ? table[keys.length - 1] : typed;

    while (length > 0 && keys[length] !== key) {
        length = table[length - 1];
    }

    return keys[length] === key ? length + 1 : 0;
}

/** Whether a key goes to a field, or comes with a modifier: never a key of the code. */
export function typing(event) {
    const target = event?.target;
    const editable = true === target?.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName);

    return editable || true === event?.ctrlKey || true === event?.metaKey || true === event?.altKey;
}

/** The text of the counter of the hunt, `%found%` and `%total%` replaced by the counts. */
export function counted(text, found, total) {
    return String(text ?? '')
        .replaceAll('%found%', String(found))
        .replaceAll('%total%', String(total));
}

/**
 * Where each egg hides among the nests of the page: `count` of them, each in a nest drawn at random, the nests used in
 * turn before one holds two.
 */
export function hiding(count, nests, random = Math.random) {
    if (0 === nests.length || count < 1) {
        return [];
    }

    const order = nests.map((nest) => [random(), nest]).sort((first, second) => first[0] - second[0]).map(([, nest]) => nest);

    return Array.from({ length: count }, (_, index) => order[index % order.length]);
}

/** The share of its pieces a decor draws on a device: fewer on few cores, little memory, or when saving data. */
export function budget(device) {
    const cores = Number(device?.hardwareConcurrency);
    let scale = Number.isFinite(cores) && cores > 0 && cores <= 4 ? 0.5 : 1;

    if (true === device?.connection?.saveData) {
        scale *= 0.5;
    }

    return scale;
}
