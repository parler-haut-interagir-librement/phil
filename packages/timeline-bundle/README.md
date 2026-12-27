# phil/timeline-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/timeline-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/timeline-bundle)

**Tell a story in dates: timelines of eras and parallel threads, with dates as loose as "c. 1820" or "18XX".**

phil/timeline-bundle puts dated entries in order and shows them as a timeline: a career, the history of a project, a
family, a fictional world. An entry may be known to the minute or only to the century: "1820", "spring 1820",
"May 1820", "c. 1820", "before 1820", "the 1820s", "19th century". The bundle sorts such dates together, by rules it
writes down, and says each as a reader would, in English or in French, with the months and the order of the parts from
ICU.

A timeline gathers its entries from sources: the entries written by hand, kept by the bundle in a table of its own, and
any service of the application that gives entries — the events of a calendar, the articles of a site. It groups them
by era, a period with a start and an end or none yet, and by thread, a line that runs beside the others: a person, a
project, a country.

The templates write a timeline as ordered lists, readable without a script and by a screen reader, with the classes of
the timeline of the PHIL UX kit. The chronicle view, an option, tells the same timeline by place: each place and what
happened there, its coordinates ready for a map.

It is a Symfony bundle. It keeps no state but the entries written by hand, and reads its sources at most one entry more
than a timeline shows.

## Status

| Part | State |
|---|---|
| `FuzzyDate`: dates to the minute, day, month, season, year, decade or century; about, on or before, on or after; fuzzed | Implemented and tested |
| `DateWriter`: dates and spans said in English or French, before the common era included | Implemented and tested |
| `Chronology`, `TimelineView`: entries of every source in order, by era and by thread, cut at the most shown | Implemented and tested |
| `ChronicleView` and `timeline_chronicle()`: the timeline by place, with coordinates for a map | Implemented and tested |
| The stores of the entries written by hand: Doctrine DBAL, with its table in the ORM's schema, and memory | Implemented and tested |
| The templates: `timeline()`, by era or by thread, ordered lists with the kit's classes | Implemented and tested |
| A form and an administration page to write entries by hand | Not planned for 0.1 |
| The source of the events of `phil/calendar-bundle` | Not planned for 0.1 |
| A map that follows the chronicle, through `phil/map-bundle` | Not planned for 0.1 |
| The calendars of fictional worlds | Not planned for 0.1 |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Dates](doc/dates.md) | The notation of dates, their order on a timeline, and how they are said. |
| [Timelines](doc/timelines.md) | Sources, eras, threads, the stores, the templates and the chronicle view. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\TimelineBundle\PhilTimelineBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_timeline.yaml
phil_timeline:
    store: doctrine
    timelines:
        career:
            title: 'Career'
            threads: { work: 'Work', talks: 'Talks' }
            eras:
                - { id: studies, title: 'Studies', start: '1994', end: '1999' }
```

```php
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;

$store->save('career', new Entry('thesis', 'A thesis on timelines', FuzzyDate::parse('1998-06'), thread: 'work'));
```

```twig
{{ timeline('career') }}
```

## Requirements

PHP 8.5 or later with `ext-intl`, `ext-mbstring` and `ext-uri`, and Symfony 8.2 or later. Twig 3.32.1 or later for the
templates; Doctrine DBAL 4 for the store `doctrine`, and Doctrine ORM 3 to add its table to the schema the ORM
generates.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
