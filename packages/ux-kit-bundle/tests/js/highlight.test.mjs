import assert from 'node:assert/strict';
import { test } from 'node:test';
import { highlight } from '../../highlight/assets/controllers/highlight_core.js';

/** The parts written on one line, those marked between brackets. */
const written = (...args) =>
    highlight(...args)
        .map(({ text, isMatch }) => (isMatch ? `[${text}]` : text))
        .join('');

test('highlight: whatever the case, the accents and the ligatures, as the server', () => {
    assert.equal(written('L’École est ouverte', 'ecole'), 'L’[École] est ouverte');
    assert.equal(written('ECOLE', 'école'), '[ECOLE]');
    assert.equal(written('E\u0301cole', 'ecole'), '[E\u0301cole]');
    assert.equal(written('Une Œuvre, Cæsar, Straße', 'oeuvre caesar strasse'), 'Une [Œuvre], [Cæsar], [Straße]');
});

test('highlight: whole words, unless asked', () => {
    assert.equal(written('port, porte, export', 'port'), '[port], porte, export');
    assert.equal(written('exporter', 'port', { isWholeWord: false }), 'ex[port]er');
    assert.equal(written('œuf', 'o e', { isWholeWord: false }), '[œ]uf');
});

test('highlight: phrases, the longest first, and terms that read as a pattern', () => {
    assert.equal(written('New York, New', ['New', ' New York ']), '[New York], [New]');
    assert.equal(written('a.c abc', 'a.c'), '[a.c] abc');
});

test('highlight: nothing searched, or nothing to search', () => {
    assert.deepEqual(highlight('a', null), [{ text: 'a', isMatch: false }]);
    assert.deepEqual(highlight('a', ' '), [{ text: 'a', isMatch: false }]);
    assert.deepEqual(highlight('', 'a'), []);
});
