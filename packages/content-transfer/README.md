# phil/content-transfer

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-transfer/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-transfer)

**Move content between sites with its media and links: a checked package, a preview before import, links rewritten,
updates instead of copies when sent again.**

phil/content-transfer moves content between two sites built on the same application, or on two applications that
agree on the items: a page with its pictures, its author and the pages it links, a chapter of a game with its maps, a
section of a wiki. The source site exports a package; the target site previews it, then imports it.

- **A package with its media and links**: the items chosen, the items they point to followed to the depth asked, and
  the bytes of every media file checked against its size and SHA-256. One JSON document: the file one site writes and
  another reads, or the answer of the source site's API.
- **A preview before anything is written**, item by item: created, updated, kept, linked to what the target site
  already has, skipped, missing or unresolved, with the links that will still point to the source site.
- **Stable identifiers**: the target site remembers, for each source site, which of its records came from which item.
  A second transfer of the same content updates it instead of copying it twice, and an import that stopped halfway,
  done again, carries on.
- **A choice per kind and per item**: copy it, attach it to the target site's own record — an author, a term —, attach
  or copy, or leave it behind.
- **Links rewritten** in every string of the fields, whatever the format of the text: an address of the source site
  becomes the address of the item on the target site; one with no item there is left as written and reported.

The library reads no database: the application's **source site** gives its records as items, and its **target site**
finds, creates and updates its own records from them, behind two interfaces. Checking who may export or import,
fetching a package from another site's API, and checking a media file's bytes before serving them belong to the
application.

It is a plain PHP library on `phil/url`, which reads every address as a browser does, and `psr/clock`. It holds no
state between calls and runs in a worker.

## Status

| Part | State |
|---|---|
| Items, their fields, references, addresses and media files, checked | Implemented and tested |
| Packages whose parts agree; the export from the source site to a chosen depth | Implemented and tested |
| The JSON document, written and read without trust, within its bounds | Implemented and tested |
| Rules by kind and by item: copy, attach, attach or copy, skip; keeping what the target site received before | Implemented and tested |
| The preview, and the import in two passes, with the identity map | Implemented and tested |
| Links of the source site rewritten or reported, in every string of the fields | Implemented and tested |
| In-memory identity map; fuzz targets for packages and links; a benchmark | Implemented and tested |
| A Symfony bundle: Doctrine identity map, export and import pages, a pull from another site's API | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the services. |
| [Transfers](doc/transfers.md) | Items, packages, rules, the preview, the import, links, bounds and trust. |
| [Extension points](doc/extension-points.md) | The ports and arguments an application chooses or implements. |
| [Testing](doc/testing.md) | The package's tests, fuzz targets and benchmark, and how to test code that transfers content. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/content-transfer
```

```php
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Planner;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;
use Symfony\Component\Clock\NativeClock;

// On the source site.
$origin = new Origin('site-a.example', ['https://site-a.example']);
$package = new Exporter($sourceSite, new NativeClock())->export($origin, [new ItemRef('page', '42')]);
$json = PackageJson::encode($package);

// On the target site.
$package = PackageJson::decode($json);
$rules = Rules::defaults()->withKind('author', Strategy::Attach);
$plan = new Planner($targetSite, $identities)->plan($package, $rules);

$plan->count(Action::Create);      // shown to the editor before importing
$report = new Importer($targetSite, $identities)->apply($plan);
$report->targetOf(new ItemRef('page', '42'));
```

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-sodium`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
