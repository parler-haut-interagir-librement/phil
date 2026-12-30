// The controller connected to a stubbed page: `node --test --import ./tests/js/register.mjs tests/js/*.test.mjs` from
// the package.

import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';

import ScreenController from '../../assets/src/screen_controller.js';

let controller;

function connect(values) {
    const streams = [];
    globalThis.EventSource = class {
        constructor(url) {
            streams.push(url);
        }

        close() {}
    };

    controller = Object.assign(new ScreenController(), {
        versionValue: 'a1',
        generatedAtValue: '2026-07-04T14:00:00Z',
        refreshAtValue: '2026-07-04T14:05:00Z',
        timeZoneValue: 'America/Toronto',
        languageValue: 'fr-CA',
        updatesUrlValue: 'https://hub.test/updates',
        staleAfterValue: 120,
        hasClockTarget: true,
        clockTarget: {},
        hasStatusTarget: false,
        ...values,
    });

    return streams;
}

afterEach(() => {
    controller.disconnect();
    delete globalThis.EventSource;
});

test('a language written as a PHP locale shows the clock and subscribes to the updates', () => {
    const streams = connect({ languageValue: 'fr_CA' });
    controller.connect();

    assert.match(controller.clockTarget.textContent, /^\d\d\D+\d\d/);
    assert.deepEqual(streams, ['https://hub.test/updates']);
});

test('a clock that cannot be written does not stop the updates', () => {
    const streams = connect({ timeZoneValue: 'Nowhere/None' });

    assert.throws(() => controller.connect(), RangeError);
    assert.deepEqual(streams, ['https://hub.test/updates']);
});
