// The arithmetic of the timer under Node's test runner: `node --test tests/js` from the package.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { ANNOUNCED, announcement, format, remaining } from '../../assets/src/clock.js';

test('the time left is written m:ss and never below zero', () => {
    assert.equal(format(600), '10:00');
    assert.equal(format(61), '1:01');
    assert.equal(format(9.9), '0:09');
    assert.equal(format(0), '0:00');
    assert.equal(format(-5), '0:00');
});

test('the time left counts from the figure of the server', () => {
    assert.equal(remaining(600, 1000, 1000), 600);
    assert.equal(remaining(600, 1000, 3500), 598);
    assert.equal(remaining(600, 0, 700000), 0);
});

test('the time is said aloud only at a few minutes and at the end', () => {
    assert.deepEqual(ANNOUNCED, [10, 5, 1]);
    assert.equal(announcement(601, 600), 10);
    assert.equal(announcement(600, 599), null);
    assert.equal(announcement(301, 299), 5);
    assert.equal(announcement(61, 60), 1);
    assert.equal(announcement(1, 0), 0);
    assert.equal(announcement(0, 0), null);
    assert.equal(announcement(500, 499), null);
    assert.equal(announcement(700, 250), 10);
});
