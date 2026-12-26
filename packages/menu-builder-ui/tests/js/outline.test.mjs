// The rules of an outline in the page. `Integration/ScriptParityTest` compares the moves with those of MenuOutline.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { dropped, endOf, isSame, moved, placeOf, without } from '../../assets/src/lib/outline.js';

const read = (written) => written.split(' ').map((row) => ({ key: row[0], depth: Number(row.slice(1)) }));
const written = (rows) => rows && rows.map((row) => row.key + row.depth).join(' ');

function* outlines(count, before = [], deepest = 0) {
    if (before.length > 0) {
        yield before;
    }

    for (let depth = 0; before.length < count && depth <= Math.min(deepest, 4); ++depth) {
        yield* outlines(count, [...before, { key: String.fromCharCode(97 + before.length), depth }], depth + 1);
    }
}

function parentOf(rows, key) {
    return placeOf(rows, key).parent;
}

test('an entry dropped goes to the closest level that fits', () => {
    const rows = read('a0 b1 c0 d0');

    assert.equal(written(dropped(rows, 'd', 0, 0, 5)), 'd0 a0 b1 c0');
    assert.equal(written(dropped(rows, 'd', 0, 3, 5)), 'd0 a0 b1 c0');
    assert.equal(written(dropped(rows, 'd', 1, 0, 5)), 'a0 d1 b1 c0');
    assert.equal(written(dropped(rows, 'd', 2, 0, 5)), 'a0 b1 d0 c0');
    assert.equal(written(dropped(rows, 'd', 2, 1, 5)), 'a0 b1 d1 c0');
    assert.equal(written(dropped(rows, 'd', 2, 9, 5)), 'a0 b1 d2 c0');
    assert.equal(written(dropped(rows, 'd', 2, 9, 2)), 'a0 b1 d1 c0');
    assert.equal(written(dropped(rows, 'd', 3, -2, 5)), 'a0 b1 c0 d0');
});

test('an entry takes what is under it along, or stays where it does not fit', () => {
    const rows = read('a0 b1 c0 d1');

    assert.equal(written(dropped(rows, 'a', 2, 1, 5)), 'c0 d1 a1 b2');
    assert.equal(written(dropped(rows, 'a', 1, 0, 5)), 'c0 a1 b2 d1');
    assert.equal(dropped(rows, 'a', 1, 0, 2), null);
    assert.equal(dropped(rows, 'z', 0, 0, 5), null);
});

test('a drop anywhere keeps an outline the server accepts', () => {
    for (const rows of outlines(5)) {
        for (const { key } of rows) {
            const at = rows.findIndex((row) => row.key === key);
            const others = [...rows.slice(0, at), ...rows.slice(endOf(rows, at))];

            for (let gap = 0; gap <= others.length; ++gap) {
                for (let wanted = -1; wanted <= 5; ++wanted) {
                    const after = dropped(rows, key, gap, wanted, 5);

                    if (!after) {
                        continue;
                    }

                    assert.deepEqual(after.map((row) => row.key).sort(), rows.map((row) => row.key));
                    after.forEach((row, index) => assert.ok(row.depth >= 0 && row.depth < 5 && row.depth <= (after[index - 1]?.depth ?? -1) + 1, written(after)));

                    if (others[gap]) {
                        assert.equal(parentOf(after, others[gap].key), parentOf(others, others[gap].key), `${written(rows)} ${key} ${gap}`);
                    }
                }
            }
        }
    }
});

test('an unknown row or move changes nothing', () => {
    const rows = read('a0 b1');

    assert.equal(moved(rows, 'z', 'up', 5), null);
    assert.equal(moved(rows, 'b', 'sideways', 5), null);
    assert.equal(without(rows, 'z'), rows);
});

test('two menus are the same when their rows are', () => {
    assert.ok(isSame(read('a0 b1'), read('a0 b1')));
    assert.ok(!isSame(read('a0 b1'), read('a0 b0')));
    assert.ok(!isSame(read('a0 b0'), read('b0 a0')));
    assert.ok(!isSame(read('a0 b0'), read('a0')));
});
