# Usage

## Declaring the datasets

A dataset of facts that concern no one, a budget for instance, takes any columns:

```php
use Phil\OpenData\Dataset;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\Licence;

$budget = Dataset::nonPersonal(
    id: 'budget-2026',
    title: 'Budget 2026',
    description: 'The budget voted for 2026, by item.',
    licence: Licence::CcBy,
    publisher: 'City of Rimouski',
    fields: [
        new Field('item', FieldType::String, 'Item'),
        new Field('amount', FieldType::Number, 'Amount', 'In Canadian dollars.'),
    ],
    keywords: ['budget', 'finances'],
);
```

A dataset drawn from personal information is an aggregate: dimensions, then one count per row. It names its line in
the register of anonymizations, where the organisation records, under section 9 of the Québec regulation (chapter
A-2.1, r. 0.1), the information anonymized, the purposes set beforehand (section 3), the qualified person who
supervises (section 4), the techniques and protection measures (section 6), the date of the risk analysis (section 7)
and of its reassessments (section 8). The library computes no risk: that analysis is a person's work.

```php
$members = Dataset::aggregate(
    id: 'members-by-region',
    title: 'Members by region',
    description: 'How many members live in each administrative region, on the day of the version.',
    licence: Licence::CcBy,
    publisher: 'The club',
    dimensions: [new Field('region', FieldType::String, 'Region')],
    count: new Field('members', FieldType::Integer, 'Members'),
    anonymizationId: '0193f6a2c7d84b1e9a4f2d6c8b0e1f37',
    threshold: 5,
);
```

The threshold is 5 by default and never under 3. A higher one suits rarer categories or smaller populations: the
analysis of the risks says which.

## Publishing a version

```php
use Phil\OpenData\OpenData;

$openData = new OpenData([$budget, $members], $versionStore, $anonymizationStatuses);

$version = $openData->publish('members-by-region', '2026-12-16', [
    ['region' => 'Bas-Saint-Laurent', 'members' => 42],
    ['region' => 'Gaspésie', 'members' => 3],
], $now);
```

Each row gives exactly the fields of the dataset, keyed by name; a cell is checked by its field: a UTF-8 text of at
most 10,000 characters, an integer (an `int`, or its decimal text), a finite number, a boolean, or a date
(`YYYY-MM-DD` or a `DateTimeInterface`). `null` is a missing value, an empty cell. Nothing is stored when a row is
refused.

The day is the one of the snapshot: never in the future, always after the latest version. A version is never
rewritten; a correction is a later version, and the earlier one stays available as it was.

The CSV file follows RFC 4180: UTF-8 without a byte order mark, a header line of the field names, CRLF line endings.
A text cell that starts with `=`, `+`, `-`, `@`, one of these signs in full width, a tab or a line break is prefixed
with an apostrophe, so that a spreadsheet shows it rather than runs it.

## Aggregates of personal information

An aggregate is published only while its line of the register says it is anonymized: `publish()` refuses it when the
reassessment is due, when the line was never analysed or its reassessment failed, and when the line does not exist.

The rows of an aggregate are unique by their dimensions, and a count is an integer of zero or more. Before the file is
written:

1. each count from 1 to the threshold minus one is suppressed, an empty cell;
2. a line of the table is the rows that differ by one dimension only; a reader who knows its total, from another table
   or a former version, works out a count suppressed alone in its line. So while a line holds exactly one suppressed
   count, its smallest other count is suppressed too, the smallest above zero first, until no line holds a single one.

Of two equal counts, the first by its dimensions is taken, whatever the order of the rows.

A reader also puts a new version beside those still published, so `publish()` does too:

- of the counts it may take, it takes first one that an earlier version suppresses: a correction then keeps the same
  empty cells, instead of showing in one file what the other hides;
- a count that an earlier version shows with the same value hides nothing, and another is suppressed with the small one;
- while no count shown in both versions differs, the counts suppressed before stay so, even above the threshold;
- when every other count of the line is already public, unchanged, nothing can hide the small one: `publish()` throws
  `PublicationRefused`, which names the day of the earlier version. Withdraw that one, or publish fewer dimensions.

Once the threshold has risen, a version still published may show a count that is now too small, unchanged in the new
one. `publish()` withdraws each such version itself, in the same transaction as it adds the new one: its file is erased,
its address answers 410 Gone, and the history keeps its day, with the moment and the reason. `Version::$withdrew` gives
their days, to tell the person who publishes:

```php
foreach ($version->withdrew as $day) {
    $notices[] = sprintf('Version of %s withdrawn. %s', $day, $openData->version($version->datasetId, $day)?->withdrawalReason);
}
```

When another version still refuses the publication, nothing is withdrawn. A withdrawal does not reach the copies
already downloaded. An earlier version that shows another small count for the same row, or any small count of a row
that has left the table, stays published: after the threshold has risen, read the history, and call `withdraw()` when
it shows one.

A version withdrawn, or of other columns, is not compared. A zero suppressed for want of another count is accepted, as
in a single table: a reader may guess it.

Zeros are kept: they single out no one. `Version::$suppressed` gives the number of counts suppressed by both steps.

Suppression protects one dataset and its versions. Two aggregates cut from the same population by different dimensions
may still give a count away by difference: the analysis of the risks looks at every table published, and at what is
public elsewhere.

## Reviewing and withdrawing

Run the review each day, for instance from the scheduler:

```php
foreach ($openData->review($now) as $withdrawal) {
    $logger->notice('Open data withdrawn', ['dataset' => $withdrawal->datasetId, 'reason' => $withdrawal->reason]);
}
```

Every aggregate whose line is not anonymized on that day is withdrawn with every version: the files are erased, the
day, size, row count and SHA-256 of each remain, with the moment and the reason of the withdrawal. Information that is
no longer anonymized is personal information again, which nothing keeps without a purpose. A reassessment that is due
withdraws too, since nothing shows that the information is still anonymized; `withdrawWhenOverdue: false` keeps such an
aggregate published until the register says it is not anonymized, or until `withdraw()` is called. A new version
publishes the dataset again once the line is anonymized again; the withdrawn versions stay withdrawn.

`withdraw()` takes down any dataset by hand, with every version and a reason.

## Reading the register of phil/privacy-bundle

```php
use Phil\OpenData\AnonymizationStatus;
use Phil\OpenData\Contract\AnonymizationStatuses;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationStatus as RegisterStatus;

final readonly class PrivacyRegisterStatuses implements AnonymizationStatuses
{
    public function __construct(private AnonymizationRegister $register) {}

    public function statusOf(string $anonymizationId, DateTimeImmutable $today): AnonymizationStatus
    {
        return match ($this->register->find($anonymizationId)?->status($today)) {
            null => AnonymizationStatus::Unknown,
            RegisterStatus::Anonymised => AnonymizationStatus::Anonymised,
            RegisterStatus::ReassessmentDue => AnonymizationStatus::ReassessmentDue,
            RegisterStatus::NotAnonymised => AnonymizationStatus::NotAnonymised,
        };
    }
}
```

The line is written with `phil:privacy:anonymization`. Its register has no status for a failed reassessment: the line
stays due until a new analysis is recorded, and the review withdraws the aggregate on that ground, unless
`withdrawWhenOverdue` is `false`. Call `withdraw()` as soon as a reassessment fails, without waiting for the review.

## Serving the files and the catalogues

`Contract\DatasetUrls` gives the absolute addresses of the page of a dataset, of the CSV file and of the
`datapackage.json` of a version. The application serves:

| Address | Content |
|---|---|
| The CSV of a version | `$openData->version($id, $day)->csv`, `text/csv; charset=utf-8`; a withdrawn version answers 410 Gone |
| Its `datapackage.json` | `DataPackage::json($dataset, $version, $urls)` |
| The catalogue | `DcatCatalog::json($url, $title, $publisher, $homepage, $openData->published(), $urls, 'fr-CA')`, `application/ld+json` |
| The page of a dataset | Its texts, `$openData->history($id)`, and the node `SchemaOrgDataset::of($published, $urls)` in the graph of the page |

The catalogue lists only the datasets with a version still published, each with its latest version: issued on the day
of its earliest version still published, modified on the day of the latest.
