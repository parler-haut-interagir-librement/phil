# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/timeline-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- Seasons: `2001-21` is spring 2001, as EDTF writes it, `22` the summer, `23` the autumn, `24` the winter, and `29` to
  `32` those of the southern hemisphere. A season sorts between the year and its first month, and is said in English and
  in French, "spring 2001", "avant le printemps 2001". `Season` names them, and `FuzzyDate::season()` builds a date.

### Changed

- `Precision` has a case more, `Season`, between `Year` and `Month`: a `match` on its cases needs it.

## Unreleased

The next version is 0.2.0-alpha.

### Changed

- **Break.** A timeline is marked `data-slot="timeline"`, `timeline-item`, `timeline-date` and `timeline-content`,
  without the classes `isTimeline…`, which `phil/ux-css` 0.9 no longer has. The styles of a site that read these classes
  read the `data-slot` instead.
- Suggests `phil/ux-css`, and refuses it before 0.9 when installed.

## 0.1.1-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-11

### Added

- `FuzzyDate`: dates known to the minute, the day, the month, the year, the decade (`182X`) or the century (`18XX`),
  about so (`~`), on or before (`..` before) or on or after (`..` after), in a text close to EDTF that it reads and
  writes back; years from -9999 to 9999, counted as astronomers do, in the proleptic Gregorian calendar; the minutes
  each date covers and the order of dates on a timeline, coarser first.
- `DateWriter`: a date or a span said in English or in French, months and order of the parts from ICU kept Gregorian
  before 1582, "c. 1820", "1820s", "19th century", "44 BCE", "since 2020".
- Timelines declared in the configuration, with their title, sources, threads, eras and the most entries shown, checked
  when the container is built.
- `Chronology`: the entries of every source of a timeline, each read up to one entry more than shown, sorted, cut at
  the most shown with the cut said, gathered by era (an entry in the first era that holds it) and by thread.
- Sources: any service of `EntrySourceInterface`, tagged by autoconfiguration; the source `entered` of the entries
  written by hand.
- Stores of the entries written by hand: `doctrine`, one table on Doctrine DBAL added to the schema the ORM generates,
  keys compared byte by byte on MySQL, rows checked again when read; `memory`, for tests.
- Entries with a title, an end, a thread, a summary, an address limited to a path of the site or `http` and `https`,
  and a place with its coordinates.
- Templates: `timeline()` writes a timeline as ordered lists with the classes of the timeline of the PHIL UX kit, by
  era or by thread, readable without a script; `timeline_view()`, `timeline_span()`, `timeline_text()` and the filter
  `timeline_date` for the application's own markup; texts in English and French, from the translator when there is
  one.
- The chronicle view, an option: `timeline_chronicle()` tells a timeline by place, each place with its coordinates in
  `data-latitude` and `data-longitude` for a map.
- A fuzz target for the reading of dates, `timeline-date`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_timeline.yaml`, its store and a first
  timeline commented.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
