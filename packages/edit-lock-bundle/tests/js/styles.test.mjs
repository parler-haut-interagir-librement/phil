import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const colours = '../../../ux-css/css/tokens/colors.css';

test('the accent takes a token PHIL UX defines', { skip: !existsSync(new URL(colours, import.meta.url)) }, () => {
    const accent = /--pel-accent:([^;]+);/.exec(read('../../assets/styles/edit-lock.css'))[1];
    const defined = read(colours);
    const known = [...accent.matchAll(/--phil-[\w-]+/g)].filter(([token]) => defined.includes(`${token}:`));

    assert.notEqual(known.length, 0, `none of the tokens of "${accent.trim()}" exists`);
});
