// Canonicalizes each `<name>.nq` of the directory with rdf-canonize, beside it as `<name>.js.nq`, or the reason it
// refused as `<name>.js.refused`. Usage: node canonize.mjs <directory>
import {readdir, readFile, writeFile} from 'node:fs/promises';
import {join} from 'node:path';
import canonize from 'rdf-canonize';

const directory = process.argv[2];

if (!directory) {
    console.error('Usage: node canonize.mjs <directory>');
    process.exit(2);
}

for (const file of (await readdir(directory)).filter((name) => /^[^.]+\.nq$/.test(name)).sort()) {
    const name = join(directory, file.slice(0, -3));
    const input = await readFile(join(directory, file), 'utf8');

    try {
        // The defaults of rdf-canonize 4: SHA-256, and a work limit on the deep hashes, as the library has.
        const canonical = await canonize.canonize(input, {
            algorithm: 'RDFC-1.0',
            inputFormat: 'application/n-quads',
            format: 'application/n-quads',
        });
        await writeFile(`${name}.js.nq`, canonical);
    } catch (error) {
        await writeFile(`${name}.js.refused`, `${error.message}\n`);
    }
}
