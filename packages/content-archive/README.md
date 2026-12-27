# phil/content-archive

**A portable content archive: the faithful UJO document, readable Markdown with YAML front matter, media, and a preview before import.**

phil/content-archive writes the contents of a site as one ZIP file that a person can open and another site can import:
each content with its UJO document exactly as it was, the same text as Markdown with a YAML front matter, its media
files, and an index. It carries a package of `phil/content-transfer`, which exports the items of a site, plans an import
and rewrites the links.

- **A manifest**: the version of the format, the source site, the items, and the size and SHA-256 of every file. A file
  missing, added or altered refuses the archive.
- **Markdown to read or to edit**: links between contents point to their files. A person may edit the Markdown files,
  zip the folder again and import it: only what they edited is read from the Markdown.
- **A preview before anything is written**, content by content: created, updated with its changes, unchanged, linked,
  missing, absent or in error.
- **Authors and absent items matched** to the records of the target site, by a person's choice, remembered for the next
  archive.
- **Metadata checked by kind**: a model says what each field holds; a wrong date names its field and leaves out that
  content, not the archive.
- **Revisions read as an editor reads them**: identical saves grouped, a text brought back recognized, a review link that
  stays on one revision, and a purge that shows what it removes and keeps the landmarks.

It is a plain PHP library, without a database or a page. It is not a backup: `phil/backup` keeps a whole site.

## Status

The code is written; its tests are not. Do not use it for contents you have no other copy of.

| Part | State |
|---|---|
| Archives written and read, with their manifest, sums and limits | Implemented, not tested |
| UJO documents written as Markdown, and edited files read back | Implemented, not tested |
| Models of metadata, preview, matches and import | Implemented, not tested |
| Revisions: groups, returns, review of one revision, purge | Implemented, not tested |
| Revisions inside the archive; pages to export and import | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and building the services. |
| [Archives](doc/archives.md) | The files of an archive, its models, its limits, and reading it without trust. |
| [Markdown](doc/markdown.md) | What the Markdown files hold, what they simplify, and how an edited one is read. |
| [Import](doc/import.md) | The preview, its outcomes, the matches, and the import. |
| [Revisions](doc/revisions.md) | Groups, returns to an older text, review links and purges. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | How to test code that uses archives. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/content-archive
```

```php
use Phil\ContentArchive\ArchiveImporter;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\FieldType;
use Phil\ContentArchive\Outcome;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Symfony\Component\Clock\NativeClock;

$models = new ContentModels(new ContentModel('page', parent: 'parent', rules: [
    new FieldRule('publishedAt', FieldType::DateTime),
], bookkeeping: ['views']));

// On the source site.
$origin = new Origin('site-a.example', ['https://site-a.example']);
$package = new Exporter($sourceSite, new NativeClock())->export($origin, [new ItemRef('page', '42')]);
$export = new ArchiveWriter($models)->write($package);
file_put_contents('site-a.zip', $export->bytes);

// On the target site.
$archive = new ArchiveReader($models)->read((string) file_get_contents('site-a.zip'));
$importer = new ArchiveImporter($targetSite, $identities, $models);
$preview = $importer->preview($archive);

$preview->count(Outcome::Created);  // shown to the editor before importing
$report = $importer->import($preview);
```

`$sourceSite`, `$targetSite` and `$identities` are the ports of `phil/content-transfer` that the application implements.

## Requirements

PHP 8.5 or later with `ext-dom`, `ext-libxml`, `ext-mbstring` and `ext-zip`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
