# phil/open-data

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/open-data/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/open-data)

**Publishes a site's open data in dated versions never rewritten: CSV with its Data Package, a DCAT catalogue and a
schema.org Dataset. An aggregate of personal information is published only while its anonymization holds, small
counts suppressed, and withdrawn with every version once it fails.**

phil/open-data is a plain PHP library.

A site declares the datasets it publishes: a budget, opening hours, the catalogue of a library, or the number of
members in each region. Each publication is a version of the day, a CSV file that is never rewritten: a correction is
a later version. Each version comes with its `datapackage.json` (Frictionless Data Package 2.0), which gives its
columns, licence and SHA-256; the site lists its datasets in a DCAT 3 catalogue, which open data portals harvest, and
gives each page a schema.org `Dataset`, which Google Dataset Search reads.

An aggregate drawn from personal information is anonymized information in the sense of section 23 of the Québec
*Act respecting the protection of personal information in the private sector*: the whole process of the regulation
(chapter A-2.1, r. 0.1) applies. The library takes the part a site can enforce:

- the aggregate holds dimensions and one count per row, nothing that identifies a person directly (section 5);
- it is published only while its line of the register of anonymizations (section 9) says it is anonymized, the
  purposes, supervisor, techniques and analysis being recorded there, for instance by phil/privacy-bundle;
- a count from 1 to the threshold minus one is suppressed, 5 by default and never under 3, then the counts that would
  give it away by difference within its line (complementary suppression);
- once the periodic reassessment (section 8) fails or is overdue, the dataset is withdrawn with every dated version:
  their files are erased, their day, size and hash remain.

A CSV cell that a spreadsheet would run as a formula is prefixed with an apostrophe.

The library holds no state of its own and reads no clock: the application gives it the stores, the register and the
moment.

## Status

| Part | State |
|---|---|
| `Dataset` and `Field`: datasets of facts and aggregates of personal information, their columns and types | Implemented |
| `OpenData`: dated versions never rewritten, withdrawal, review against the register of anonymizations | Implemented |
| Small counts suppressed, with complementary suppression | Implemented |
| CSV (RFC 4180) neutralised against formulas | Implemented |
| `datapackage.json`, DCAT 3 catalogue in JSON-LD, schema.org `Dataset` | Implemented |
| The stores in memory, for tests | Implemented |
| A Doctrine store, the routes and the Symfony integration | Not planned yet |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Declaring datasets, publishing, aggregates and the register of anonymizations, withdrawing, serving the files. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/open-data
```

```php
use Phil\OpenData\Dataset;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\Licence;
use Phil\OpenData\OpenData;

$members = Dataset::aggregate(
    'members-by-region', 'Members by region', 'How many members live in each region.', Licence::CcBy, 'The club',
    [new Field('region', FieldType::String, 'Region')],
    new Field('members', FieldType::Integer, 'Members'),
    anonymizationId: $lineOfTheRegister,
);

$openData = new OpenData([$members], $versionStore, $anonymizationStatuses);
$version = $openData->publish('members-by-region', '2026-12-16', $rows, $now);
$openData->review($now);
```

Run the review each day: it withdraws the aggregates that are no longer anonymized.

## Requirements

PHP 8.5 or later. The schema.org node is built with phil/structured-data, installed with the package.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
