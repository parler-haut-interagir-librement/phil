// Each controller with a behaviour has a core beside it, in plain JavaScript: a web component or another framework takes
// the core, never the controller.
import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const KIT = fileURLToPath(new URL('../..', import.meta.url));

/** Timers around a popover, nothing to decide. */
const WITHOUT_CORE = ['dropdown_menu_sub_controller.js'];

const scripts = readdirSync(KIT, { withFileTypes: true })
    .filter((entry) => entry.isDirectory())
    .map((entry) => join(KIT, entry.name, 'assets/controllers'))
    .filter((directory) => existsSync(directory))
    .flatMap((directory) => readdirSync(directory).map((file) => join(directory, file)));

const shared = existsSync(join(KIT, 'assets')) ? readdirSync(join(KIT, 'assets')).map((file) => join(KIT, 'assets', file)) : [];
const cores = [...scripts, ...shared].filter((file) => file.endsWith('_core.js'));

const code = (file) =>
    readFileSync(file, 'utf8')
        .replace(/\/\*[\s\S]*?\*\//g, '')
        .replace(/^\s*\/\/.*$/gm, '');

test('every controller imports its core', () => {
    const without = scripts
        .filter((file) => file.endsWith('_controller.js') && !WITHOUT_CORE.includes(basename(file)))
        .filter((file) => {
            const core = basename(file).replace('_controller.js', '_core.js');

            return !existsSync(join(dirname(file), core)) || !code(file).includes(`from './${core}'`);
        })
        .map((file) => basename(file));

    assert.deepEqual(without, []);
});

test('a core reads neither Stimulus, nor the page, nor the storage', () => {
    for (const file of cores) {
        const source = code(file);

        assert.doesNotMatch(source, /@hotwired|\bdocument\.|\bwindow\.|\bnavigator\b|\blocalStorage\b|\bsessionStorage\b/, basename(file));

        for (const [, specifier] of source.matchAll(/\bfrom '([^']+)'/g)) {
            assert.match(specifier, /^\.\//, `${basename(file)} imports ${specifier}`);
        }
    }
});

test('a core has a name of its own: they are all copied in one directory', () => {
    const names = cores.map((file) => basename(file));

    assert.deepEqual(names, [...new Set(names)]);
});
