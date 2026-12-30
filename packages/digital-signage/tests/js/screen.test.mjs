// The decisions of the screen controller, under Node's test runner.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    announcedVersion,
    clockTime,
    fillTime,
    isStale,
    MAX_RELOAD_MS,
    MIN_RELOAD_MS,
    RETRY_MS,
    reloadDelay,
    retryDelay,
    shouldReload,
} from '../../assets/src/screen.js';

const now = Date.parse('2026-07-04T14:00:00Z');

test('the page is reloaded when it is due, never sooner than a second nor later than five minutes', () => {
    assert.equal(reloadDelay('2026-07-04T14:00:30+00:00', now), 30000);
    assert.equal(reloadDelay('2026-07-04T10:00:30-04:00', now), 30000);
    assert.equal(reloadDelay('2026-07-04T13:59:00Z', now), MIN_RELOAD_MS);
    assert.equal(reloadDelay('2026-07-04T15:00:00Z', now), MAX_RELOAD_MS);
    assert.equal(reloadDelay('soon', now), 60000);
});

test('a failed reload is retried later at each failure, up to five minutes', () => {
    assert.equal(retryDelay(1), RETRY_MS);
    assert.equal(retryDelay(2), RETRY_MS * 2);
    assert.equal(retryDelay(3), RETRY_MS * 4);
    assert.equal(retryDelay(0), RETRY_MS);
    assert.equal(retryDelay(20), MAX_RELOAD_MS);
});

test('a page is stale once it is older than the threshold, or when its instant cannot be read', () => {
    assert.equal(isStale('2026-07-04T13:59:00Z', now, 120), false);
    assert.equal(isStale('2026-07-04T13:58:00Z', now, 120), false);
    assert.equal(isStale('2026-07-04T13:57:59Z', now, 120), true);
    assert.equal(isStale('', now, 120), true);
});

test('only an update of ours with another version reloads the page', () => {
    assert.equal(announcedVersion('{"version":"b2","refreshAt":"2026-07-04T14:05:00+00:00"}'), 'b2');
    assert.equal(announcedVersion('{"version":""}'), null);
    assert.equal(announcedVersion('{"version":3}'), null);
    assert.equal(announcedVersion('null'), null);
    assert.equal(announcedVersion('not json'), null);
    assert.equal(shouldReload('a1', 'b2'), true);
    assert.equal(shouldReload('a1', 'a1'), false);
    assert.equal(shouldReload('a1', null), false);
});

test('the clock shows the time of day of the screen time zone, on 24 hours', () => {
    assert.equal(clockTime(now, 'America/Toronto', 'en'), '10:00');
    assert.equal(clockTime(Date.parse('2026-07-04T21:05:00Z'), 'Europe/Paris', 'fr'), '23:05');
    assert.equal(clockTime(now, '', ''), '14:00');
});

test('the clock takes a language as PHP and the system write it', () => {
    const canadian = clockTime(now, 'America/Toronto', 'fr-CA');

    assert.notEqual(canadian, clockTime(now, 'America/Toronto', 'en'));

    for (const language of ['fr_CA', 'fr_CA.UTF-8', 'fr_CA@euro', 'fr_CA_POSIX']) {
        assert.equal(clockTime(now, 'America/Toronto', language), canadian, language);
    }

    assert.equal(clockTime(now, 'UTC', 'zh_Hant_TW'), clockTime(now, 'UTC', 'zh-Hant-TW'));
    assert.equal(clockTime(now, 'America/Toronto', 'not a language'), '10:00');
});

test('the last update fills in its time', () => {
    assert.equal(fillTime('Offline — last updated at {time}', '10:00'), 'Offline — last updated at 10:00');
    assert.equal(fillTime('Offline', '10:00'), 'Offline');
});
