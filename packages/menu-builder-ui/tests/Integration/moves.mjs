// Applies the moves of the script to the cases of ScriptParityTest, read from the standard input.
import { readFileSync } from 'node:fs';

import { moved, placeOf, without } from '../../assets/src/lib/outline.js';

const written = (rows) => rows && rows.map((row) => row.key + row.depth).join(' ');

const results = JSON.parse(readFileSync(0, 'utf8')).map((outline) => {
    const rows = outline.split(' ').map((row) => ({ key: row[0], depth: Number(row.slice(1)) }));

    return rows.map(({ key }) => ({
        moves: [1, 2, 3, 4, 5].map((levels) =>
            ['up', 'down', 'in', 'out'].map((move) => written(moved(rows, key, move, levels))),
        ),
        without: written(without(rows, key)),
        place: Object.values(placeOf(rows, key)),
    }));
});

process.stdout.write(JSON.stringify(results));
