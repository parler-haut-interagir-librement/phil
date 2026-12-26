// The rules of MenuOutline, on rows `{ key, depth }` from top to bottom: a row is under the closest one above it that
// is less deep. The server checks them again.

/** Where what is under a row stops. */
export function endOf(rows, at) {
    let end = at + 1;

    while (end < rows.length && rows[end].depth > rows[at].depth) {
        ++end;
    }

    return end;
}

function parentOf(rows, at) {
    for (let index = at - 1; index >= 0; --index) {
        if (rows[index].depth < rows[at].depth) {
            return index;
        }
    }

    return -1;
}

function previousSiblingOf(rows, at) {
    for (let index = at - 1; index >= 0 && rows[index].depth >= rows[at].depth; --index) {
        if (rows[index].depth === rows[at].depth) {
            return index;
        }
    }

    return -1;
}

function shifted(rows, by) {
    return rows.map((row) => ({ ...row, depth: row.depth + by }));
}

function swapped(rows, first, second, end) {
    return [...rows.slice(0, first), ...rows.slice(second, end), ...rows.slice(first, second), ...rows.slice(end)];
}

/** How many levels a row and what is under it take. */
function heightOf(block) {
    return Math.max(...block.map((row) => row.depth)) - block[0].depth + 1;
}

/** The rows after a move — `up`, `down`, `in` or `out` —, or `null` when the row cannot go there. */
export function moved(rows, key, move, levels) {
    const at = rows.findIndex((row) => row.key === key);

    if (at < 0) {
        return null;
    }

    const end = endOf(rows, at);
    const block = rows.slice(at, end);
    const previous = previousSiblingOf(rows, at);

    if ('up' === move) {
        return previous < 0 ? null : swapped(rows, previous, at, end);
    }

    if ('down' === move) {
        return end < rows.length && rows[end].depth === rows[at].depth
            ? swapped(rows, at, end, endOf(rows, end))
            : null;
    }

    if ('in' === move) {
        return previous < 0 || rows[at].depth + 1 + heightOf(block) > levels
            ? null
            : [...rows.slice(0, at), ...shifted(block, 1), ...rows.slice(end)];
    }

    const parent = parentOf(rows, at);

    if ('out' !== move || parent < 0) {
        return null;
    }

    const after = endOf(rows, parent);

    return [...rows.slice(0, at), ...rows.slice(end, after), ...shifted(block, -1), ...rows.slice(after)];
}

/** The rows without one: those under it go up one level. */
export function without(rows, key) {
    const at = rows.findIndex((row) => row.key === key);

    if (at < 0) {
        return rows;
    }

    const end = endOf(rows, at);

    return [...rows.slice(0, at), ...shifted(rows.slice(at + 1, end), -1), ...rows.slice(end)];
}

/** The position of a row among its siblings and its level, both from 1, and the key of the row that holds it. */
export function placeOf(rows, key) {
    const at = rows.findIndex((row) => row.key === key);
    const parent = parentOf(rows, at);
    const siblings = rows
        .slice(parent + 1, parent < 0 ? rows.length : endOf(rows, parent))
        .filter((row) => row.depth === rows[at].depth);

    return {
        position: siblings.findIndex((row) => row.key === key) + 1,
        count: siblings.length,
        level: rows[at].depth + 1,
        parent: parent < 0 ? null : rows[parent].key,
    };
}

/**
 * The rows once a row is dropped before the `gap`-th of the others, at the depth closest to the one wanted; `null` when
 * it fits at no depth there. The row that follows keeps the one it is under.
 */
export function dropped(rows, key, gap, wanted, levels) {
    const at = rows.findIndex((row) => row.key === key);

    if (at < 0) {
        return null;
    }

    const end = endOf(rows, at);
    const block = rows.slice(at, end);
    const others = [...rows.slice(0, at), ...rows.slice(end)];
    const lowest = others[gap]?.depth ?? 0;
    const highest = Math.min(gap > 0 ? others[gap - 1].depth + 1 : 0, levels - heightOf(block));

    if (highest < lowest) {
        return null;
    }

    const depth = Math.min(highest, Math.max(lowest, wanted));

    return [...others.slice(0, gap), ...shifted(block, depth - block[0].depth), ...others.slice(gap)];
}

/** Whether two lists of rows are the same menu. */
export function isSame(first, second) {
    return (
        first.length === second.length &&
        first.every((row, index) => row.key === second[index].key && row.depth === second[index].depth)
    );
}
