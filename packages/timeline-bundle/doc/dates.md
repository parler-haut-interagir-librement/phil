# Dates

A `FuzzyDate` is a date known to the century, the decade, the year, the month, the day or the minute, which may be
about so, on or before it, or on or after it. It carries no time zone: it is written as it was lived.

## The notation

Its text is close to EDTF, the extended date and time format of ISO 8601-2:

| Text | Means |
|---|---|
| `1820` | The year 1820 |
| `1820-05` | May 1820 |
| `1820-05-14` | 14 May 1820 |
| `1820-05-14T09:30` | 14 May 1820 at 9:30 |
| `182X` | The 1820s, 1820 to 1829 |
| `18XX` | The years 1800 to 1899 |
| `1820~` | About 1820 |
| `..1820` | On or before 1820 |
| `1820..` | On or after 1820 |
| `-0043-03-15` | 15 March 44 BCE |

Years run from -9999 to 9999, written with four digits, and count as astronomers do: year `0000` is 1 BCE, year `-0001`
is 2 BCE. The calendar is the proleptic Gregorian one, before 1582 too. A date has one qualifier at most: `~`, `..`
before it or `..` after it. A decade or a century starts at year 0 or after.

```php
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Precision;
use Phil\TimelineBundle\Domain\Qualifier;

$date = FuzzyDate::parse('1820~');
$same = FuzzyDate::of(1820, qualifier: Qualifier::Circa);
$decade = FuzzyDate::decade(1827);                          // 182X
$day = FuzzyDate::fromDateTime($event->startsAt(), Precision::Day);

$date->toString();          // '1820~', which parse() reads back to the same date
$date->machineReadable();   // '1820', for the attribute datetime of an HTML time
```

`parse()` refuses anything else with `InvalidDate`: a month or a day that does not exist, February 29 of a common year,
an hour without its minute, spaces around the text, two qualifiers, `-0000`. `machineReadable()` gives null for a
decade, a century and a year before year 1, which HTML cannot say.

## The order on a timeline

A date covers minutes, from its first to its last: `1820` covers the whole year, `182X` ten years. `compare()` orders
two dates:

1. by the minute each sorts at: its first minute, or the minute after its last when it means "on or after";
2. then "on or before" first and "on or after" last;
3. then the coarser first, so that "1820" heads the days of 1820.

```text
1819-12-31T23:59, ..1820, 182X, 1820, 1820~, 1820-01, 1820-01-01, 1820-05-14, 1821-01-01, 1820..
```

"About 1820" sorts with 1820. "On or after 1820" sorts at the first minute of 1821, after the dates of 1821 that start
then. An entry that ends has the order of its start.

## How a date is said

`DateWriter` says a date as a reader would, in a locale: the months and the order of the parts come from ICU, the words
around them from the texts of the bundle, in English and in French.

| Text | English | French |
|---|---|---|
| `1820-05-14` | May 14, 1820 | 14 mai 1820 |
| `182X` | 1820s | années 1820 |
| `18XX` | 19th century | 19e siècle |
| `1820~` | c. 1820 | vers 1820 |
| `..1820-05` | before May 1820 | avant mai 1820 |
| `-0043-03-15` | March 15, 44 BCE | 15 mars 44 av. J.-C. |

A century written `18XX` is said as the century most of its years belong to, "19th century", as people say it. A span
is said from its start to its end, or since its start when it has no end yet: "1994 to 1999", "since 2020".

```php
use Phil\TimelineBundle\Application\DateWriter;

$writer->write(FuzzyDate::parse('1820~'), 'fr');                         // 'vers 1820'
$writer->span(FuzzyDate::parse('1994'), FuzzyDate::parse('1999'));       // '1994 to 1999'
```

Without a locale, the writer takes the translator's, else English. Without a translator, the texts come from the
bundle's own catalog of the locale's language, English when it has none.
