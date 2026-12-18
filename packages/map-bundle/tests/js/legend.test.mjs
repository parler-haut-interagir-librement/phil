import assert from 'node:assert/strict';
import { test } from 'node:test';

import { clusterPoints, matches, normalize, readCluster, shownText } from '../../assets/src/lib/legend.js';

test('a search ignores case, accents and extra spaces', () => {
    assert.equal(normalize('  Théâtre   du  NOUVEAU-Monde '), 'theatre du nouveau-monde');
    assert.equal(normalize('Ça\tva\nbien'), 'ca va bien');
    assert.equal(normalize(42), '42');
});

test('a place matches when it holds every word of the query, in any order', () => {
    assert.ok(matches('', 'Main hall'));
    assert.ok(matches('   ', 'Main hall'));
    assert.ok(matches('hall', 'Main hall'));
    assert.ok(matches('HALL main', 'Main hall'));
    assert.ok(matches('theatre', 'Théâtre Outremont'));
    assert.ok(!matches('hall park', 'Main hall'));
    assert.ok(!matches('salle', 'Main hall'));
});

test('the status says how many places are shown', () => {
    assert.equal(shownText('%shown% of %total% shown', 2, 5), '2 of 5 shown');
    assert.equal(shownText('%shown%/%total% — %shown%', 1, 3), '1/3 — 1');
});

test('the clustering is read from the server, checked', () => {
    assert.deepEqual(readCluster({ radius: 48, label: '%count% places here' }), {
        radius: 48,
        label: '%count% places here',
    });
    assert.deepEqual(readCluster({ radius: 48 }), { radius: 48, label: '%count%' });
    assert.deepEqual(readCluster({ radius: 1, label: 3 }), { radius: 1, label: '%count%' });
    assert.deepEqual(readCluster({ radius: 200 }), { radius: 200, label: '%count%' });
    assert.equal(readCluster(null), null);
    assert.equal(readCluster('48'), null);
    assert.equal(readCluster({ radius: 0 }), null);
    assert.equal(readCluster({ radius: 201 }), null);
    assert.equal(readCluster({ radius: 4.5 }), null);
});

test('points in the same cell form one group, at their middle', () => {
    const groups = clusterPoints(
        [
            { x: 10, y: 10 },
            { x: 300, y: 300 },
            { x: 30, y: 20 },
            { x: 47.9, y: 47.9 },
            { x: 48, y: 10 },
        ],
        48,
    );

    assert.deepEqual(groups, [
        { members: [0, 2, 3], x: (10 + 30 + 47.9) / 3, y: (10 + 20 + 47.9) / 3 },
        { members: [1], x: 300, y: 300 },
        { members: [4], x: 48, y: 10 },
    ]);
    assert.deepEqual(clusterPoints([], 48), []);
    assert.deepEqual(
        clusterPoints(
            [
                { x: -1, y: -1 },
                { x: 0, y: 0 },
            ],
            48,
        ),
        [
            { members: [0], x: -1, y: -1 },
            { members: [1], x: 0, y: 0 },
        ],
    );
});
