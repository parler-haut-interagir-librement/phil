// The Intl computations of the controllers under Node's test runner: `node --test tests/js` from the package.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { browserZone, knownLocale, offset, write } from '../../assets/src/zones.js';

const instant = new Date('2026-12-12T00:00:00Z');

test('the browser reports an IANA zone', () => {
    assert.match(browserZone(), /^[A-Za-z_]+(\/[A-Za-z0-9_+-]+)*$/);
});

test('two zones that share an offset at an instant are told apart from those that do not', () => {
    assert.equal(offset(instant, 'America/Toronto'), 'GMT-05:00');
    assert.equal(offset(instant, 'America/New_York'), offset(instant, 'America/Toronto'));
    assert.equal(offset(instant, 'Asia/Kolkata'), 'GMT+05:30');
    assert.equal(offset(new Date('2026-07-01T00:00:00Z'), 'America/Toronto'), 'GMT-04:00');
});

test('a time is written in a zone, its short name apart', () => {
    assert.deepEqual(write(instant, 'America/Toronto', 'en-US', 'none', 'short'), {
        text: '7:00 PM',
        abbreviation: 'EST',
    });
    assert.deepEqual(write(instant, 'America/Regina', 'en-US', 'medium', 'none'), {
        text: 'Dec 11, 2026',
        abbreviation: 'CST',
    });
    assert.equal(write(instant, 'Europe/Paris', 'fr-FR', 'medium', 'short').text, '12 déc. 2026, 01:00');
});

test('a locale the browser does not know gives way to its own', () => {
    assert.equal(knownLocale('fr-CA'), 'fr-CA');
    assert.equal(knownLocale('not a locale'), undefined);
    assert.equal(knownLocale(''), undefined);
});
