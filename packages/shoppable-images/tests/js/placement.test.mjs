import assert from 'node:assert/strict';
import { test } from 'node:test';

import { placeCard } from '../../assets/src/placement.js';

const viewport = { width: 1000, height: 800 };
const card = { width: 200, height: 100 };

function point(left, top) {
    return { left, top, width: 24, height: 24 };
}

test('a card goes under its point, centred on it', () => {
    assert.deepEqual(placeCard(point(488, 388), card, viewport), { left: 400, top: 420 });
});

test('a card stays inside the window at the sides and in the corners', () => {
    assert.deepEqual(placeCard(point(0, 388), card, viewport), { left: 8, top: 420 });
    assert.deepEqual(placeCard(point(976, 388), card, viewport), { left: 792, top: 420 });
    assert.deepEqual(placeCard(point(0, 0), card, viewport), { left: 8, top: 32 });
    assert.deepEqual(placeCard(point(976, 776), card, viewport), { left: 792, top: 668 });
});

test('a card goes above its point when it does not fit below and there is more room above', () => {
    // 660 + 24 + 8 + 100 + 8 is the last that fits.
    assert.equal(placeCard(point(488, 660), card, viewport).top, 692);
    assert.equal(placeCard(point(488, 661), card, viewport).top, 553);
});

test('a card that fits on neither side goes where there is more room, inside the window', () => {
    const tall = { width: 200, height: 600 };

    assert.equal(placeCard(point(488, 300), tall, viewport).top, 192);
    assert.equal(placeCard(point(488, 500), tall, viewport).top, 8);
});

test('a card larger than the window shows its start', () => {
    assert.deepEqual(placeCard(point(488, 388), { width: 1200, height: 900 }, viewport), { left: 8, top: 8 });
});

test('a point scrolled out of the window leaves its card inside it', () => {
    assert.equal(placeCard(point(488, -500), card, viewport).top, 8);
    assert.equal(placeCard(point(488, 2000), card, viewport).top, 692);
});
