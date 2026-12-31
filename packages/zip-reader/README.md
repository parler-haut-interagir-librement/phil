# phil/zip-reader

**Read a ZIP archive somebody else made: size, number and compression ratio bounded, unsafe paths refused, checksums
verified, nothing extracted to disk.**

phil/zip-reader is a plain PHP library over the zip extension of PHP. It is for the archives an application receives: a
course package, a campaign to restore, a document.

- **The whole archive is checked first**: one unsafe entry refuses it, before anything is uncompressed.
- **Everything is bounded**: the size of the archive, its entries, each file, all of them, and the compression ratio.
- **Safe paths only**: no `../`, no absolute path, no backslash, no symbolic link, no two names that differ only by
  case.
- **The headers are not believed**: the size and the checksum of a file are verified as it is read.
- **Nothing is extracted**: a file is read by its name, whole or piece by piece; where it goes is your choice.
- **A reason for each refusal**, which an application translates.

## Status

| Part | State |
|---|---|
| Opening an archive from a file or from its bytes | Implemented and tested |
| Limits and safe paths | Implemented and tested |
| Reading a file whole or in pieces | Implemented and tested |
| Counting the values of a JSON file | Implemented and tested |
| Encrypted archives | Not supported; refused |
| Writing an archive | Not supported: `ZipArchive` does it |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Reading an archive](doc/reading.md) | Opening, listing, reading in pieces, and what to do with a refusal. |
| [Limits and security](doc/limits-and-security.md) | Every limit and check, and what the library does not check. |
| [Extension points](doc/extension-points.md) | What an application may set, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/zip-reader
```

```php
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Limits;
use Phil\ZipReader\ZipReader;

$reader = new ZipReader(new Limits(archiveBytes: 50 * 1024 * 1024, entries: 2_000));

try {
    $archive = $reader->open('/path/to/upload.zip');
    $manifest = $archive->read('manifest.json', maxBytes: 4 * 1024 * 1024);
    $archive->close();
} catch (ArchiveRefused $refused) {
    echo $refused->reason->name, "\n";
}
```

## Requirements

PHP 8.5 or later, with the mbstring and zip extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
