import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { fromField, fromPointer, nudge, toField } from '../../assets/src/positions.js';

const cases = JSON.parse(readFileSync(new URL('../Fixtures/positions.json', import.meta.url), 'utf8'));

test('a field is read as the server reads it', () => {
    for (const [text, hundredths] of Object.entries(cases.accepted)) {
        assert.equal(fromField(text), hundredths, JSON.stringify(text));
    }

    for (const text of [...cases.refused, '', ' ']) {
        assert.equal(fromField(text), null, JSON.stringify(text));
    }
});

test('hundredths are written with a point and no trailing zero', () => {
    assert.deepEqual([0, 5, 1205, 1250, 10000].map(toField), ['0', '0.05', '12.05', '12.5', '100']);
});

test('every position a pointer may give comes back from its field', () => {
    for (let hundredths = 0; hundredths <= 10000; hundredths++) {
        assert.equal(fromField(toField(hundredths)), hundredths);
    }
});

test('a pointer outside the image is brought back to its edge', () => {
    const rect = { left: 100, top: 50, width: 300, height: 200 };

    assert.deepEqual(fromPointer(200, 100, rect), { left: 3333, top: 2500 });
    assert.deepEqual(fromPointer(0, 0, rect), { left: 0, top: 0 });
    assert.deepEqual(fromPointer(900, 900, rect), { left: 10000, top: 10000 });
});

test('an arrow moves by one percent, by a tenth with Shift, and stays on the image', () => {
    const from = { left: 5000, top: 5000 };

    assert.deepEqual(nudge(from, 'ArrowLeft', false), { left: 4900, top: 5000 });
    assert.deepEqual(nudge(from, 'ArrowRight', true), { left: 5010, top: 5000 });
    assert.deepEqual(nudge(from, 'ArrowUp', false), { left: 5000, top: 4900 });
    assert.deepEqual(nudge(from, 'ArrowDown', true), { left: 5000, top: 5010 });
    assert.deepEqual(nudge({ left: 30, top: 9990 }, 'ArrowLeft', false), { left: 0, top: 9990 });
    assert.deepEqual(nudge({ left: 30, top: 9990 }, 'ArrowDown', false), { left: 30, top: 10000 });
});

test('any other key is left to the browser', () => {
    for (const key of ['Tab', 'Enter', 'Escape', 'a', 'toString', 'constructor']) {
        assert.equal(nudge({ left: 0, top: 0 }, key, false), null, key);
    }
});
