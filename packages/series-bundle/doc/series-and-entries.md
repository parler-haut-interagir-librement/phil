# Series and entries

## Targets

An entry points to a target, as the application names it: a type — `article`, `lesson`, `episode` — and an identifier
in that type. The bundle never reads the target; it keeps the title the entry was given, for the table of contents, and
the application gives it a new one with `SeriesEntries::retitle()` when the target is renamed.

```php
use Phil\SeriesBundle\Domain\ValueObject\Target;

$target = new Target('lesson', '42'); // its key is "lesson:42"
```

A type is 1 to 64 lowercase ASCII letters, digits, `.`, `_` or `-`, starting with a letter, never `:`; an identifier is
1 to 191 bytes of printable UTF-8 without spaces. The option `target_types` bounds the types accepted.

## Series

`SeriesCatalog` creates a series with a title, the cadence it announces, and the way its entries open:

```php
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;

$series = $catalog->create('Linear algebra');                     // ongoing, no cadence, entries open by date
$course = $catalog->create('Week by week', 'P1W', Unlock::Drip, 'P1W');

$catalog->changeStatus($series->id(), SeriesStatus::Paused);      // dispatches SeriesStatusChanged
$catalog->announce($series->id(), 'P2W');                         // or null for none
$catalog->unlockBy($series->id(), Unlock::Sequential);
$catalog->remove($series->id());                                  // its seasons, entries and starts go with it
```

A series is ongoing, paused or finished. A cadence and a drip interval are ISO 8601 durations of whole numbers, such as
`P1W`, `P1M` or `PT12H`, from one hour to 366 days, measured from 1 January 2000. Removing a series keeps the readings
of its targets, which other series may hold.

## Entries and their order

```php
$entry = $entries->add($series->id(), new Target('lesson', '1'), 'Vectors');
$entries->add($series->id(), new Target('lesson', '2'), 'Matrices', null, new DateTimeImmutable('2027-01-04 08:00'));

$entries->moveBefore($second->id(), $entry->id());
$entries->moveAfter($entry->id(), $third->id());
$entries->schedule($entry->id(), new DateTimeImmutable('2027-01-11 08:00')); // or null: open from the start
$entries->remove($entry->id());                                              // the entries after it move up
```

An entry is added at the end of the series, or of a season. A target appears once in a series —
`TargetNotAllowed` otherwise — and in as many series as the application wants, each with its own place. The order is
said by before and after, never by a number: the places go from 1 without a gap, across the seasons, and are numbered
again at each move and removal. A series holds 10,000 entries at most. `EntryAdded` is dispatched for each entry added,
for the application to tell the followers of the series.

## Seasons

A series may have seasons: parts, modules, volumes. It has none, or every one of its entries sits in one.

```php
$part1 = $seasons->add($series->id(), 'Basics');  // the first season takes the entries already there
$part2 = $seasons->add($series->id(), 'Advanced');

$entries->add($series->id(), new Target('lesson', '9'), 'Eigenvalues');           // at the end of the last season
$entries->add($series->id(), new Target('lesson', '3'), 'Bases', $part1->id());   // at the end of "Basics"
$entries->moveToSeason($entry->id(), $part2->id());
$seasons->moveBefore($part2->id(), $part1->id());                                 // its entries move with it
$seasons->remove($part2->id());                                                   // only when empty
```

An entry moved before or after another takes the season of that one. A series holds 100 seasons at most.

## The table of contents, previous and next

```php
$contents = $navigation->tableOfContents($series->id());

foreach ($contents->seasons as $season) {
    foreach ($contents->entriesOf($season) as $entry) {
        // "Season {$season->position()}, episode {$contents->numberInSeason($entry)}: {$entry->title()}"
    }
}

$around = $navigation->neighbours($series->id(), new Target('lesson', '2')); // ->previous, ->current, ->next, ->total
$memberships = $navigation->entriesOf(new Target('lesson', '2'));          // its entry in every series
$expected = $navigation->nextExpected($series->id());
```

The next entry is expected one cadence after the latest entry already out — its own date, or the day it was added
without one —, for an ongoing series that announces a cadence and has an entry out; otherwise `nextExpected()` answers
null.

## The structured data

`SeriesJsonLd` writes the structured data of schema.org, from addresses the application gives already parsed as
`Uri\WhatWg\Url`:

```php
use Uri\WhatWg\Url;

$data = $jsonLd->series($contents, new Url('https://example.org/series/algebra'), fn (Entry $entry): Url => $this->urlOf($entry));
$part = $jsonLd->partOf($series, new Url('https://example.org/series/algebra'), $entry); // isPartOf and position
```

The series is a `CreativeWorkSeries` whose `hasPart` lists, by position, the entries already out; an entry whose date
is to come is left out. The application encodes the array in a `<script type="application/ld+json">` element.
