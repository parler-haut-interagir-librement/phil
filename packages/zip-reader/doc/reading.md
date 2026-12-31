# Reading an archive

## Opening

`ZipReader::open()` takes the path of a file, `openString()` the bytes of an archive. The second keeps them in a
temporary file, removed when the archive is closed or forgotten.

Both check the whole directory of the archive: every name, size and ratio. An `Archive` you hold has passed these
checks, and its files are not uncompressed yet.

## Listing

```php
foreach ($archive->entries() as $entry) {
    echo $entry->name, ' ', $entry->bytes, "\n";
}
```

`files()` gives the names alone. Directories are left out.

When a person zips a folder again, macOS and Windows add files of their own: `__MACOSX/`, `.DS_Store`, `Thumbs.db`,
`desktop.ini`. They are listed as the others. An application that refuses the files it does not expect leaves them out
with `EntryPath::isSystemFile()`.

## Reading

`read()` gives a whole file. Pass `maxBytes` when you know how large it should be: a manifest of 4 MiB at most, for
example.

For a file too large for memory, `chunks()` gives it piece by piece:

```php
use Phil\ZipReader\Exception\ArchiveRefused;

$target = fopen('/path/to/private/picture', 'wb');

try {
    foreach ($archive->chunks('files/0001.webp') as $chunk) {
        fwrite($target, $chunk);
    }
} catch (ArchiveRefused $refused) {
    unlink('/path/to/private/picture');

    throw $refused;
} finally {
    fclose($target);
}
```

The size and the checksum are known only after the last piece: **throw away what you wrote when the reading is
refused**. Choose the name of the target yourself, never the one of the entry.

## Counting JSON values

A small JSON file can take a hundred times its size once decoded. `JsonValues` counts its values first, for all the
files of an archive together:

```php
use Phil\ZipReader\JsonValues;

$values = new JsonValues(limit: 500_000);

foreach (['manifest.json', 'pages.json'] as $name) {
    $json = $archive->read($name, maxBytes: 4 * 1024 * 1024);
    $values->add($json);
    $data[$name] = json_decode($json, true, 64, \JSON_THROW_ON_ERROR);
}
```

## Refusals

| Exception | Means |
|---|---|
| `ArchiveRefused` | The archive or one of its files is not read. `$reason` is an `ArchiveProblem`; `$entry` and `$limit` complete it. |
| `ArchiveClosed` | Your code reads after `close()`. |
| `InvalidLimits` | Your code sets a limit below 1. |
| `TemporaryFileFailed` | The server cannot write the temporary file of `openString()`. |

Translate `$reason` for the person who sent the archive. The message is for a developer. It holds the name of the entry,
which the archive chose: its hidden characters are replaced and it is cut to 120 columns, but it is still to be escaped
in a page.
