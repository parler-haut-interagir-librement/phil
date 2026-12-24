// The decisions of the PDF viewer controller under Node's test runner: `node --test tests/js` from the package.

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { drawingScale, MAX_PAGES, needsScriptedViewer, pageLabel, pagesToDraw } from '../../assets/src/viewer.js';

test('the scripted viewer is offered only where the browser has no PDF viewer, or does not say', () => {
    assert.equal(needsScriptedViewer({ pdfViewerEnabled: true }), false);
    assert.equal(needsScriptedViewer({ pdfViewerEnabled: false }), true);
    assert.equal(needsScriptedViewer({}), true);
});

test('the pages drawn start at the opening page and stop at the last or after MAX_PAGES', () => {
    assert.deepEqual(pagesToDraw(3, 1), [1, 2, 3]);
    assert.deepEqual(pagesToDraw(5, 4), [4, 5]);
    assert.deepEqual(pagesToDraw(1, 1), [1]);
    assert.equal(pagesToDraw(500, 1).length, MAX_PAGES);
    assert.deepEqual(pagesToDraw(500, 480).at(-1), 500);
    assert.deepEqual(pagesToDraw(500, 10).at(-1), 10 + MAX_PAGES - 1);
});

test('an opening page past the last, before the first or not a whole number starts at the first', () => {
    assert.deepEqual(pagesToDraw(2, 9), [1, 2]);
    assert.deepEqual(pagesToDraw(2, 0), [1, 2]);
    assert.deepEqual(pagesToDraw(2, 1.5), [1, 2]);
    assert.deepEqual(pagesToDraw(0, 1), []);
});

test('a page is drawn as wide as its box, sharper on a dense screen, at most four times its size', () => {
    assert.equal(drawingScale(600, 300, 1), 0.5);
    assert.equal(drawingScale(600, 300, 2), 1);
    assert.equal(drawingScale(100, 1000, 1), 4);
    assert.equal(drawingScale(600, 600, 0), 1);
    assert.equal(drawingScale(0, 600, 1), 1);
    assert.equal(drawingScale(600, 0, 1), 1);
});

test('the label of a drawn page fills in its number', () => {
    assert.equal(pageLabel('Page {page} of “Slides”', 3), 'Page 3 of “Slides”');
    assert.equal(pageLabel('Slides', 3), 'Slides');
});

test('PDF.js is asked for from 6.2.108, the release that fixes CVE-2026-16633', () => {
    const { peerDependencies, symfony } = JSON.parse(
        readFileSync(new URL('../../assets/package.json', import.meta.url), 'utf8'),
    );
    const [major, minor, patch] = peerDependencies['pdfjs-dist'].replace('^', '').split('.').map(Number);

    assert.equal(symfony.importmap['pdfjs-dist'], peerDependencies['pdfjs-dist']);
    assert.ok(major > 6 || (major === 6 && (minor > 2 || (minor === 2 && patch >= 108))));
});
