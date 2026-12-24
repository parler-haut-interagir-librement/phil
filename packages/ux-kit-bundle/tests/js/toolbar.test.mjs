import assert from 'node:assert/strict';
import { test } from 'node:test';
import { kept, moved } from '../../assets/toolbar_core.js';

test('toolbar: the side arrows, stopping at the ends', () => {
    assert.equal(moved('ArrowRight', 0, 3), 1);
    assert.equal(moved('ArrowRight', 2, 3), 2);
    assert.equal(moved('ArrowLeft', 2, 3), 1);
    assert.equal(moved('ArrowLeft', 0, 3), 0);
    assert.equal(moved('ArrowDown', 0, 3), null);
    assert.equal(moved('ArrowUp', 1, 3), null);
    assert.equal(moved('Home', 2, 3), 0);
    assert.equal(moved('End', 0, 3), 2);
    assert.equal(moved('a', 0, 3), null);
    assert.equal(moved('toString', 0, 3), null);
});

test('toolbar: right to left, and upright', () => {
    assert.equal(moved('ArrowRight', 1, 3, { rtl: true }), 0);
    assert.equal(moved('ArrowLeft', 1, 3, { rtl: true }), 2);
    assert.equal(moved('ArrowDown', 0, 3, { vertical: true }), 1);
    assert.equal(moved('ArrowUp', 1, 3, { vertical: true, rtl: true }), 0);
    assert.equal(moved('ArrowRight', 0, 3, { vertical: true }), null);
});

test('toolbar: a control taken away, and none left', () => {
    assert.equal(kept(3, 3), 2);
    assert.equal(kept(1, 3), 1);
    assert.equal(kept(-1, 3), 0);
    assert.equal(kept(0, 0), -1);
    assert.equal(moved('ArrowRight', 5, 3), 2);
    assert.equal(moved('End', 0, 0), null);
});
