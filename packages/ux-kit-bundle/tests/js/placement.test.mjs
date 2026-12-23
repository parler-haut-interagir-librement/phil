// The stylesheet alone places what opens: no controller computes a place, nor writes one.

import assert from 'node:assert/strict';
import { glob, readFile } from 'node:fs/promises';
import { test } from 'node:test';

const kit = new URL('../../', import.meta.url).pathname;

for (const recipe of ['date-picker', 'dropdown-menu', 'popover', 'tooltip']) {
    test(`${recipe}: placed by the stylesheet alone`, async () => {
        for await (const file of glob(`${recipe}/assets/controllers/*.js`, { cwd: kit })) {
            const source = await readFile(kit + file, 'utf8');

            assert.doesNotMatch(source, /placement\(|getBoundingClientRect|style\.(?:inset|top|left)|'(?:scroll|resize)'/, file);
        }
    });
}
