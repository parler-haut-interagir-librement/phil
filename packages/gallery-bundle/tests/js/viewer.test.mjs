// The computations of the gallery viewer controller under Node's test runner: `node --test tests/js` from the package.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { positionText, SWIPE, stepFrom, swipeStep } from '../../assets/src/viewer.js';

test('the arrows go to the photo before or after, and stop at either end', () => {
    assert.equal(stepFrom('ArrowRight', 0, 3), 1);
    assert.equal(stepFrom('ArrowLeft', 2, 3), 1);
    assert.equal(stepFrom('ArrowRight', 2, 3), null);
    assert.equal(stepFrom('ArrowLeft', 0, 3), null);
});

test('Home and End go to the first and the last photo', () => {
    assert.equal(stepFrom('Home', 2, 3), 0);
    assert.equal(stepFrom('End', 0, 3), 2);
    assert.equal(stepFrom('Home', 0, 3), null);
    assert.equal(stepFrom('End', 2, 3), null);
});

test('the arrows follow the reading order of a right-to-left page', () => {
    assert.equal(stepFrom('ArrowLeft', 0, 3, true), 1);
    assert.equal(stepFrom('ArrowRight', 1, 3, true), 0);
    assert.equal(stepFrom('ArrowRight', 0, 3, true), null);
});

test('another key moves nothing', () => {
    assert.equal(stepFrom('Enter', 0, 3), null);
    assert.equal(stepFrom('ArrowUp', 1, 3), null);
    assert.equal(stepFrom('ArrowRight', 0, 1), null);
});

test('a swipe across turns to the next photo or the one before', () => {
    assert.equal(swipeStep(-SWIPE, 0), 1);
    assert.equal(swipeStep(SWIPE, 10), -1);
    assert.equal(swipeStep(-SWIPE, 0, true), -1);
    assert.equal(swipeStep(SWIPE + 30, -20, true), 1);
});

test('a short swipe, or one more up or down than across, turns nothing', () => {
    assert.equal(swipeStep(-(SWIPE - 1), 0), 0);
    assert.equal(swipeStep(SWIPE - 1, 0), 0);
    assert.equal(swipeStep(-80, 80), 0);
    assert.equal(swipeStep(80, -120), 0);
    assert.equal(swipeStep(0, 0), 0);
});

test('the text that says which photo is shown', () => {
    assert.equal(positionText('Photo {position} of {total}', 0, 12), 'Photo 1 of 12');
    assert.equal(positionText('{position}/{total} — {position}', 4, 5), '5/5 — 5');
});
