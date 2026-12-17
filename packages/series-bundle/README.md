# phil/series-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/series-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/series-bundle)

**Publish articles, tutorials or lessons as a series: ordered entries and seasons, previous and next, reader progress,
entries opened by date, in turn or by drip.**

phil/series-bundle gives a Symfony application the series of a blog, a podcast or a course: a run of articles, a
tutorial in parts, a course delivered week after week. A series holds entries in an order of reading, each pointing to a
target the application names by a type and an identifier — an article, a lesson, an episode —, with the title it had
kept for the table of contents. A target appears once in a series, and in as many series as the application wants, each
with its own place. The order is said by "before" and "after", never by a number typed in: the places go from 1 without
a gap. A series may have seasons — parts, modules, volumes —, and then every entry sits in one.

It is for any Symfony application that publishes in parts and whose readers come back: the table of contents, the links
to the previous and next entries, the status of the series (ongoing, paused, finished) and the date the next entry is
expected from the cadence it announces. For a course, it keeps each member's progress: the entries read, the next one to
read, the share read, and the entries still locked, opened at their own date, once the one before is read, or by drip, a
number of days after the member started. Reading the last entry dispatches an event a certificate can listen to. The
bundle never reads the targets: who may see a series, and what a member paid for, stay with the application.

It is a Symfony bundle on Doctrine ORM. It checks every value where it enters, bounds every series, dispatches events
that carry identifiers only, and writes the structured data of schema.org for a series and its entries. Members are
stable identifiers, never email addresses; the export of a member's reading answers an access request, and its erasure
an erasure request.

## Status

| Part | State |
|---|---|
| `SeriesCatalog`: series with a title, a status, a cadence and a way of opening their entries | Implemented and tested |
| `SeriesSeasons`, `SeriesEntries`: seasons and entries ordered by before and after, a target once per series | Implemented and tested |
| `SeriesNavigation`: table of contents, previous and next, the series of a target, the next entry expected | Implemented and tested |
| `ReadingTracker`: starts, readings counted in every series, progress, entries opened by date, in turn or by drip | Implemented and tested |
| `ReaderPrivacy`: export and erasure of a member; `SeriesPrivacy` for phil/privacy-bundle | Implemented and tested |
| `NotifySeriesFollowers`: the followers of a series told of each new entry through phil/follow-bundle | Implemented and tested |
| `SeriesJsonLd`: `CreativeWorkSeries` and `isPartOf` of schema.org | Implemented and tested |
| `DoctrineSeriesRepository`, `InMemorySeriesRepository` | Implemented and tested, on SQLite |
| Twig templates of the table of contents, with the reader's progress, and of previous and next, in English and French | Implemented and tested |
| Controllers | Not written: the application renders the templates from its own controllers |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, enabling the bundle, the tables. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Series and entries](doc/series-and-entries.md) | Series, seasons, entries, their order, the table of contents and the structured data. |
| [Reading and progress](doc/reading-and-progress.md) | Readings, progress, the ways entries open, export and erasure, followers. |
| [Templates](doc/templates.md) | The Twig templates of the table of contents and of previous and next, their variables and blocks. |
| [Extension points](doc/extension-points.md) | The events, the store, and what the application adds. |
| [Testing](doc/testing.md) | The bundle's tests and its benchmark. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\SeriesBundle\PhilSeriesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_series.yaml
phil_series:
    target_types: [article, lesson]
```

```php
$series = $catalog->create('Linear algebra', 'P1W', Unlock::Drip, 'P1W');
$entries->add($series->id(), new Target('lesson', '42'), 'Vectors');
$reading->markRead($memberId, new Target('lesson', '42'));
$progress = $reading->progress($memberId, $series->id()); // ->percent(), ->next, ->entries
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
